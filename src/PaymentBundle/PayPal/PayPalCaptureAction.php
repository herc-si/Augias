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

namespace Augias\PaymentBundle\PayPal;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Doctrine\ORM\EntityManagerInterface;
use Money\Currencies\ISOCurrencies;
use Money\Currency;
use Money\Formatter\DecimalMoneyFormatter;
use Money\Money;
use Payum\Core\Action\ActionInterface;
use Payum\Core\ApiAwareInterface;
use Payum\Core\Exception\RequestNotSupportedException;
use Payum\Core\Exception\UnsupportedApiException;
use Payum\Core\Reply\HttpRedirect;
use Payum\Core\Request\Capture;
use Payum\Core\Security\TokenInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function in_array;
use function is_array;
use function is_string;
use function mb_substr;
use function sprintf;
use function str_ends_with;
use function substr;

/**
 * Sends the customer to PayPal for the amount of the payment and, when they
 * come back to the same address, takes the money they approved.
 *
 * Nothing is taken before they are back: an approval left there, by closing
 * the page, costs the customer nothing. What PayPal then keeps on hold (a
 * review, a currency the company does not hold) is pending, and followed by
 * {@see PayPalPaymentRefresher}.
 *
 * @see \Augias\PaymentBundle\Tests\PayPal\PayPalCaptureActionTest
 */
final class PayPalCaptureAction implements ActionInterface, ApiAwareInterface
{
    /**
     * The customer can still pay, by going back to PayPal and choosing
     * another card or account.
     */
    private const array BACK_TO_PAYPAL = ['INSTRUMENT_DECLINED', 'PAYER_ACTION_REQUIRED', 'REDIRECT_PAYER_FOR_ALTERNATE_FUNDING'];

    /**
     * PayPal refuses decimals in these, the ISO gives them two.
     */
    private const array WITHOUT_DECIMALS = ['HUF', 'TWD'];

    private const int MAX_LENGTH = 127;

    private ?PayPalCredentials $credentials = null;

    public function __construct(
        private readonly PayPalClient $client,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function setApi($api): void
    {
        if (! $api instanceof PayPalCredentials) {
            throw new UnsupportedApiException('Not supported: expected the company\'s PayPal credentials.');
        }

        $this->credentials = $api;
    }

    /**
     * @param Capture $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        /** @var Payment $payment */
        $payment = $request->getModel();
        $details = PayPalOutcome::detailsOf($payment);

        if (isset($details[PayPalOutcome::DETAIL_STATUS])) {
            return;
        }

        $credentials = $this->credentials ?? throw new UnsupportedApiException('No PayPal credentials set for this gateway.');
        $order = $details[PayPalOutcome::DETAIL_ORDER] ?? null;

        try {
            if (! is_string($order)) {
                $this->open($payment, $credentials, $request->getToken());
            }

            $this->settle($payment, $credentials, $order);
        } catch (PayPalException $e) {
            $this->logger->error('PayPal failed for an invoice payment.', ['exception' => $e, 'payment' => (string) $payment->getId()]);
            PayPalOutcome::Failed->note($payment, $e->getMessage());
        }
    }

    private function open(Payment $payment, PayPalCredentials $credentials, ?TokenInterface $token): never
    {
        if (! $token instanceof TokenInterface) {
            throw new PayPalException('A PayPal payment needs a capture token to come back to.', refused: true);
        }

        $invoice = $payment->getInvoice();
        $label = $invoice instanceof Invoice
            ? $this->translator->trans('payment.online.line_item', ['%number%' => $invoice->getInvoiceId()])
            : $this->translator->trans('payment.online.line_item_without_invoice');

        $order = $this->client->createOrder($credentials, [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'amount' => [
                    'currency_code' => (string) $payment->getCurrencyCode(),
                    'value' => $this->amount($payment),
                ],
                'description' => mb_substr($label, 0, self::MAX_LENGTH),
                'custom_id' => (string) $payment->getId(),
                // PayPal refuses a second payment under a number it has seen:
                // an invoice paid in two parts needs two.
                'invoice_id' => mb_substr(sprintf('%s-%s', $invoice?->getInvoiceId() ?: 'AUGIAS', $payment->getId()), 0, self::MAX_LENGTH),
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'brand_name' => mb_substr((string) $payment->getCompany()->getName(), 0, self::MAX_LENGTH),
                'shipping_preference' => 'NO_SHIPPING',
                'user_action' => 'PAY_NOW',
                // No eCheck, which clears days later.
                'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
                // Back to the capture address either way: what happened is
                // read from the order, never from which button they used.
                'return_url' => $token->getTargetUrl(),
                'cancel_url' => $token->getTargetUrl(),
            ]]],
        ], (string) $payment->getId());

        $approval = $this->approvalUrl($order);

        if (! is_string($order['id'] ?? null) || null === $approval) {
            throw new PayPalException('PayPal opened an order without an id or an address.', refused: true);
        }

        $payment->setDetails([
            ...PayPalOutcome::detailsOf($payment),
            PayPalOutcome::DETAIL_ORDER => $order['id'],
            PayPalOutcome::DETAIL_APPROVAL => $approval,
        ]);
        $this->entityManager->flush();

        throw new HttpRedirect($approval);
    }

    private function settle(Payment $payment, PayPalCredentials $credentials, string $id): void
    {
        $order = $this->client->order($credentials, $id);
        $capture = PayPalOutcome::captureIn($order);

        if (null !== $capture) {
            PayPalOutcome::record($payment, $capture);

            return;
        }

        if ('APPROVED' !== ($order['status'] ?? null)) {
            PayPalOutcome::Cancelled->note($payment);

            return;
        }

        $details = PayPalOutcome::detailsOf($payment);
        $attempt = (int) ($details[PayPalOutcome::DETAIL_ATTEMPT] ?? 1);

        try {
            $capture = PayPalOutcome::captureIn($this->client->captureOrder($credentials, $id, sprintf('%s-%d', $payment->getId(), $attempt)));
        } catch (PayPalException $e) {
            if (in_array($e->issue, self::BACK_TO_PAYPAL, true) && is_string($details[PayPalOutcome::DETAIL_APPROVAL] ?? null)) {
                // A new request id, or PayPal would repeat this refusal.
                $payment->setDetails([...$details, PayPalOutcome::DETAIL_ATTEMPT => $attempt + 1]);
                $this->entityManager->flush();

                throw new HttpRedirect($details[PayPalOutcome::DETAIL_APPROVAL]);
            }

            if ($e->refused && 'ORDER_ALREADY_CAPTURED' !== $e->issue) {
                throw $e;
            }

            // No answer: the money may have been taken. Never "failed", which
            // would have the customer pay twice.
            $this->logger->warning('PayPal did not say whether it took an invoice payment.', ['exception' => $e, 'payment' => (string) $payment->getId()]);
            $capture = $this->captureAfterAll($credentials, $id);
        }

        if (null === $capture) {
            PayPalOutcome::Pending->note($payment, 'PayPal has not confirmed the payment yet.');

            return;
        }

        PayPalOutcome::record($payment, $capture);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function captureAfterAll(PayPalCredentials $credentials, string $id): ?array
    {
        try {
            return PayPalOutcome::captureIn($this->client->order($credentials, $id));
        } catch (PayPalException) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $order
     */
    private function approvalUrl(array $order): ?string
    {
        foreach (is_array($order['links'] ?? null) ? $order['links'] : [] as $link) {
            if (is_array($link) && in_array($link['rel'] ?? null, ['payer-action', 'approve'], true) && is_string($link['href'] ?? null)) {
                return $link['href'];
            }
        }

        return null;
    }

    private function amount(Payment $payment): string
    {
        $currency = (string) $payment->getCurrencyCode();

        if ('' === $currency) {
            throw new PayPalException('A PayPal payment needs a currency.', refused: true);
        }

        $amount = new DecimalMoneyFormatter(new ISOCurrencies())->format(new Money((int) $payment->getTotalAmount(), new Currency($currency)));

        return in_array($currency, self::WITHOUT_DECIMALS, true) && str_ends_with($amount, '.00') ? substr($amount, 0, -3) : $amount;
    }

    public function supports($request): bool
    {
        return $request instanceof Capture && $request->getModel() instanceof Payment;
    }
}
