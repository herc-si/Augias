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

namespace Augias\PaymentBundle\Tests\Stripe;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\PaymentAction\Request\StatusRequest;
use Augias\PaymentBundle\Stripe\StripeCaptureAction;
use Augias\PaymentBundle\Stripe\StripeCheckoutClient;
use Augias\PaymentBundle\Stripe\StripeKeys;
use Augias\PaymentBundle\Stripe\StripeStatusAction;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Payum\Core\Model\Token;
use Payum\Core\Reply\HttpRedirect;
use Payum\Core\Request\Capture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Translation\IdentityTranslator;
use function array_shift;
use function parse_str;

/**
 * Card payments through Stripe Checkout: payum/stripe's checkout.js had no
 * 3-D Secure, and cards issued in Europe were declined (03/12/2026).
 */
#[CoversClass(StripeCaptureAction::class)]
#[CoversClass(StripeStatusAction::class)]
#[CoversClass(StripeCheckoutClient::class)]
final class StripeCaptureActionTest extends TestCase
{
    /**
     * @var list<array{method: string, url: string, body: string, headers: list<string>}>
     */
    private array $calls = [];

    public function testTheCustomerIsSentToAStripePageForTheAmountDue(): void
    {
        $payment = $this->payment();
        $action = $this->action(new JsonMockResponse(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']));

        Carbon::setTestNow('2026-12-03 20:00:00');

        try {
            $action->execute($this->capture($payment));
            self::fail('Expected a redirect to Stripe.');
        } catch (HttpRedirect $redirect) {
            self::assertSame('https://checkout.stripe.com/c/pay/cs_1', $redirect->getUrl());
        } finally {
            Carbon::setTestNow();
        }

        self::assertSame('cs_1', $payment->getDetails()[StripeCaptureAction::DETAIL_SESSION] ?? null);

        self::assertSame('POST', $this->calls[0]['method']);
        self::assertSame('https://api.stripe.com/v1/checkout/sessions', $this->calls[0]['url']);
        self::assertContains('Authorization: Bearer sk_test_company', $this->calls[0]['headers']);

        parse_str($this->calls[0]['body'], $sent);
        self::assertSame('payment', $sent['mode']);
        self::assertSame(['card'], $sent['payment_method_types']);
        self::assertSame('12000', $sent['line_items'][0]['price_data']['unit_amount']);
        self::assertSame('eur', $sent['line_items'][0]['price_data']['currency']);
        self::assertSame('payment.online.line_item', $sent['line_items'][0]['price_data']['product_data']['name']);
        self::assertSame('client@example.com', $sent['customer_email']);
        self::assertSame('https://app.example/payment/capture/abc', $sent['success_url']);
        self::assertSame('https://app.example/payment/capture/abc', $sent['cancel_url']);
        self::assertSame('FACT-7-2026', $sent['metadata']['invoice']);
        // Closed after an hour rather than Stripe's 24.
        self::assertSame((string) Carbon::parse('2026-12-03 21:00:00')->getTimestamp(), $sent['expires_at']);
    }

    public function testAPaidSessionCapturesThePayment(): void
    {
        $payment = $this->payment([StripeCaptureAction::DETAIL_SESSION => 'cs_1']);
        $action = $this->action(new JsonMockResponse(['id' => 'cs_1', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']));

        $action->execute($this->capture($payment));

        self::assertSame('https://api.stripe.com/v1/checkout/sessions/cs_1', $this->calls[0]['url']);
        self::assertSame('pi_1', $payment->getDetails()['stripe_payment_intent'] ?? null);
        self::assertSame(PaymentStatus::Captured->value, $this->statusOf($payment));
    }

    /**
     * Back from Stripe without paying: the page is closed, so it cannot be
     * paid later behind a payment already recorded as cancelled.
     */
    public function testComingBackWithoutPayingCancelsAndClosesThePage(): void
    {
        $payment = $this->payment([StripeCaptureAction::DETAIL_SESSION => 'cs_1']);
        $action = $this->action(
            new JsonMockResponse(['id' => 'cs_1', 'status' => 'open', 'payment_status' => 'unpaid']),
            new JsonMockResponse(['id' => 'cs_1', 'status' => 'expired']),
        );

        $action->execute($this->capture($payment));

        self::assertSame('https://api.stripe.com/v1/checkout/sessions/cs_1/expire', $this->calls[1]['url']);
        self::assertSame(PaymentStatus::Cancelled->value, $this->statusOf($payment));
    }

    public function testAStripeRefusalFailsThePaymentWithItsReason(): void
    {
        $payment = $this->payment();
        $action = $this->action(new JsonMockResponse(['error' => ['message' => 'Invalid API Key provided']], ['http_code' => 401]));

        $action->execute($this->capture($payment));

        self::assertSame(PaymentStatus::Failed->value, $this->statusOf($payment));
        self::assertStringContainsString('Invalid API Key provided', (string) $payment->getMessage());
    }

    public function testAPaymentNotYetSentToStripeIsNew(): void
    {
        self::assertSame(PaymentStatus::New->value, $this->statusOf($this->payment()));
    }

    private function action(JsonMockResponse ...$responses): StripeCaptureAction
    {
        $queue = $responses;
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$queue): JsonMockResponse {
            $this->calls[] = ['method' => $method, 'url' => $url, 'body' => (string) ($options['body'] ?? ''), 'headers' => $options['headers'] ?? []];

            return array_shift($queue) ?? self::fail('Unexpected call to Stripe: ' . $url);
        });

        $action = new StripeCaptureAction(
            new StripeCheckoutClient($client),
            $this->createStub(EntityManagerInterface::class),
            new IdentityTranslator(),
            new NullLogger(),
        );
        $action->setApi(new StripeKeys('sk_test_company'));

        return $action;
    }

    /**
     * @param array<string, mixed> $details
     */
    private function payment(array $details = []): Payment
    {
        $invoice = new Invoice();
        $invoice->setInvoiceId('FACT-7-2026');

        $payment = new Payment();
        $payment->setInvoice($invoice);
        $payment->setTotalAmount(12000);
        $payment->setCurrencyCode('EUR');
        $payment->setClientEmail('client@example.com');
        $payment->setDetails($details);

        return $payment;
    }

    private function capture(Payment $payment): Capture
    {
        $token = new Token();
        $token->setTargetUrl('https://app.example/payment/capture/abc');
        $token->setDetails($payment);

        $capture = new Capture($token);
        $capture->setModel($payment);

        return $capture;
    }

    private function statusOf(Payment $payment): string
    {
        $status = new StatusRequest($payment);
        new StripeStatusAction()->execute($status);

        return (string) $status->getValue();
    }
}
