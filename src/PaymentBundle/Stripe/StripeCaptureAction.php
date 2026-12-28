<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\PaymentBundle\Stripe;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Payum\Core\Action\ActionInterface;
use Payum\Core\ApiAwareInterface;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\Exception\UnsupportedApiException;
use Payum\Core\Reply\HttpRedirect;
use Payum\Core\Request\Capture;
use Payum\Core\Security\TokenInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;
use function is_array;
use function is_string;
use function strtolower;

/**
 * Sends the customer to a Stripe Checkout page for the amount of the payment,
 * and, when they come back to the same address, reads from Stripe what came
 * of it.
 *
 * Cards only: a card is settled before the customer is back, so what Stripe
 * says then is final. A SEPA debit or a bank redirect settles days later and
 * would need Stripe to call back, which a company's key alone does not set up.
 *
 * What Stripe said is kept in the payment's details, under DETAIL_STATUS,
 * for {@see StripeStatusAction}.
 *
 * @see \Augias\PaymentBundle\Tests\Stripe\StripeCaptureActionTest
 */
final class StripeCaptureAction implements ActionInterface, ApiAwareInterface
{
    public const string DETAIL_SESSION = 'stripe_session_id';

    public const string DETAIL_STATUS = 'stripe_status';

    public const string DETAIL_INTENT = 'stripe_payment_intent';

    public const string CAPTURED = 'captured';

    public const string CANCELLED = 'cancelled';

    public const string FAILED = 'failed';

    private ?StripeKeys $keys = null;

    public function __construct(
        private readonly StripeCheckoutClient $client,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function setApi($api): void
    {
        if (! $api instanceof StripeKeys) {
            throw new UnsupportedApiException('Not supported: expected the company\'s Stripe keys.');
        }

        $this->keys = $api;
    }

    /**
     * @param Capture $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        /** @var Payment $payment */
        $payment = $request->getModel();
        /** @var array<string, mixed> $details */
        $details = is_array($payment->getDetails()) ? $payment->getDetails() : [];

        if (isset($details[self::DETAIL_STATUS])) {
            return;
        }

        $keys = $this->keys ?? throw new UnsupportedApiException('No Stripe key set for this gateway.');
        $session = is_string($details[self::DETAIL_SESSION] ?? null) ? $details[self::DETAIL_SESSION] : null;

        try {
            if (null === $session) {
                $this->open($payment, $details, $keys, $request->getToken());
            }

            $this->settle($payment, $details, $keys, $session);
        } catch (RuntimeException $e) {
            $this->logger->error('Stripe Checkout failed for an invoice payment.', ['exception' => $e, 'payment' => (string) $payment->getId()]);
            $details[self::DETAIL_STATUS] = self::FAILED;
            $payment->setDetails($details);
            $payment->setMessage($e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $details
     */
    private function open(Payment $payment, array $details, StripeKeys $keys, ?TokenInterface $token): never
    {
        if (! $token instanceof TokenInterface) {
            throw new RuntimeException('A Stripe payment needs a capture token to come back to.');
        }

        $invoice = $payment->getInvoice();
        $label = $invoice instanceof Invoice
            ? $this->translator->trans('payment.online.line_item', ['%number%' => $invoice->getInvoiceId()])
            : $this->translator->trans('payment.online.line_item_without_invoice');

        $parameters = [
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower((string) $payment->getCurrencyCode()),
                    'unit_amount' => (int) $payment->getTotalAmount(),
                    'product_data' => ['name' => $label],
                ],
            ]],
            'payment_intent_data' => ['description' => $label],
            'client_reference_id' => (string) $payment->getId(),
            'metadata' => ['payment' => (string) $payment->getId(), 'invoice' => $invoice?->getInvoiceId() ?? ''],
            // Back to the capture address either way: what happened is read
            // from the session, never from which button brought them back.
            'success_url' => $token->getTargetUrl(),
            'cancel_url' => $token->getTargetUrl(),
            'locale' => 'auto',
            // Left by the browser's back button, the page told Augias nothing
            // and stayed payable for Stripe's 24 hours, next to the new one a
            // second try opens. An hour leaves time to pay (Stripe's floor is
            // 30 minutes), and a forgotten page closes by itself.
            'expires_at' => Carbon::now()->addHour()->getTimestamp(),
        ];

        if (is_string($payment->getClientEmail()) && '' !== $payment->getClientEmail()) {
            $parameters['customer_email'] = $payment->getClientEmail();
        }

        $session = $this->client->createSession($keys, $parameters, 'augias-payment-' . $payment->getId());

        if (! is_string($session['id'] ?? null) || ! is_string($session['url'] ?? null)) {
            throw new RuntimeException('Stripe opened a Checkout Session without an id or an address.');
        }

        $details[self::DETAIL_SESSION] = $session['id'];
        $payment->setDetails($details);
        $this->entityManager->flush();

        throw new HttpRedirect($session['url']);
    }

    /**
     * @param array<string, mixed> $details
     */
    private function settle(Payment $payment, array $details, StripeKeys $keys, string $id): void
    {
        $session = $this->client->session($keys, $id);

        if ('paid' === ($session['payment_status'] ?? null)) {
            $details[self::DETAIL_STATUS] = self::CAPTURED;
            $details[self::DETAIL_INTENT] = is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null;
        } else {
            // Back without paying (the "back" link, or a declined card left
            // there): the page is closed, so it cannot be paid later behind
            // a payment Augias has already recorded as cancelled.
            if ('open' === ($session['status'] ?? null)) {
                $this->client->expireSession($keys, $id);
            }

            $details[self::DETAIL_STATUS] = self::CANCELLED;
        }

        $payment->setDetails($details);
    }

    public function supports($request): bool
    {
        return $request instanceof Capture && $request->getModel() instanceof Payment;
    }
}
