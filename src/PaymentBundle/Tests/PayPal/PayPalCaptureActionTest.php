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

namespace Augias\PaymentBundle\Tests\PayPal;

use Augias\CoreBundle\Entity\Company;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\PaymentAction\Request\StatusRequest;
use Augias\PaymentBundle\PayPal\PayPalCaptureAction;
use Augias\PaymentBundle\PayPal\PayPalClient;
use Augias\PaymentBundle\PayPal\PayPalCredentials;
use Augias\PaymentBundle\PayPal\PayPalOutcome;
use Augias\PaymentBundle\PayPal\PayPalStatusAction;
use Doctrine\ORM\EntityManagerInterface;
use Payum\Core\Model\Token;
use Payum\Core\Reply\HttpRedirect;
use Payum\Core\Request\Capture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Translation\IdentityTranslator;
use function array_shift;
use function json_decode;
use function str_ends_with;

#[CoversClass(PayPalCaptureAction::class)]
#[CoversClass(PayPalStatusAction::class)]
#[CoversClass(PayPalClient::class)]
#[CoversClass(PayPalOutcome::class)]
final class PayPalCaptureActionTest extends TestCase
{
    private const string APPROVAL = 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1';

    private const array OPENED = [
        PayPalOutcome::DETAIL_ORDER => 'ORDER1',
        PayPalOutcome::DETAIL_APPROVAL => self::APPROVAL,
    ];

    /**
     * @var list<array{method: string, url: string, body: string, headers: list<string>}>
     */
    private array $calls = [];

    public function testTheCustomerIsSentToPayPalForTheAmountDue(): void
    {
        $payment = $this->payment();

        $this->assertSentToPayPal($payment, new JsonMockResponse([
            'id' => 'ORDER1',
            'status' => 'PAYER_ACTION_REQUIRED',
            'links' => [['rel' => 'self', 'href' => 'https://api'], ['rel' => 'payer-action', 'href' => self::APPROVAL]],
        ], ['http_code' => 201]));

        self::assertSame('ORDER1', $payment->getDetails()[PayPalOutcome::DETAIL_ORDER] ?? null);
        self::assertSame('https://api-m.sandbox.paypal.com/v2/checkout/orders', $this->calls[0]['url']);
        self::assertContains('Authorization: Bearer token', $this->calls[0]['headers']);

        $sent = json_decode($this->calls[0]['body'], true, flags: JSON_THROW_ON_ERROR);
        $unit = $sent['purchase_units'][0];
        self::assertSame('CAPTURE', $sent['intent']);
        self::assertSame(['currency_code' => 'EUR', 'value' => '120.05'], $unit['amount']);
        self::assertStringStartsWith('FACT-7-2026-', $unit['invoice_id']);

        $context = $sent['payment_source']['paypal']['experience_context'];
        self::assertSame('Acme', $context['brand_name']);
        self::assertSame('https://app.example/payment/capture/abc', $context['return_url']);
        self::assertSame('https://app.example/payment/capture/abc', $context['cancel_url']);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function amounts(): iterable
    {
        yield 'two decimals' => ['EUR', 5, '0.05'];
        yield 'no decimals' => ['JPY', 1200, '1200'];
        yield 'no decimals for PayPal only' => ['HUF', 120000, '1200'];
    }

    #[DataProvider('amounts')]
    public function testTheAmountIsWrittenAsPayPalReadsIt(string $currency, int $amount, string $expected): void
    {
        $payment = $this->payment();
        $payment->setCurrencyCode($currency);
        $payment->setTotalAmount($amount);

        $this->assertSentToPayPal($payment, new JsonMockResponse(['id' => 'ORDER1', 'links' => [['rel' => 'approve', 'href' => self::APPROVAL]]]));

        $sent = json_decode($this->calls[0]['body'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($expected, $sent['purchase_units'][0]['amount']['value']);
    }

    /**
     * @return iterable<string, array{string, PaymentStatus}>
     */
    public static function captures(): iterable
    {
        yield 'taken' => ['COMPLETED', PaymentStatus::Captured];
        yield 'on hold' => ['PENDING', PaymentStatus::Pending];
        // The order itself is COMPLETED all the same.
        yield 'declined' => ['DECLINED', PaymentStatus::Failed];
    }

    #[DataProvider('captures')]
    public function testAnApprovedOrderIsCaptured(string $capture, PaymentStatus $expected): void
    {
        $payment = $this->payment(self::OPENED);

        $this->action(new JsonMockResponse(['status' => 'APPROVED']), $this->completed($capture))->execute($this->capture($payment));

        self::assertSame('https://api-m.sandbox.paypal.com/v2/checkout/orders/ORDER1/capture', $this->calls[1]['url']);
        self::assertSame('{}', $this->calls[1]['body']);
        self::assertSame('CAPTURE1', $payment->getDetails()[PayPalOutcome::DETAIL_CAPTURE] ?? null);
        self::assertSame($expected->value, $this->statusOf($payment));
    }

    public function testComingBackWithoutApprovingCancels(): void
    {
        $payment = $this->payment(self::OPENED);

        $this->action(new JsonMockResponse(['status' => 'PAYER_ACTION_REQUIRED']))->execute($this->capture($payment));

        self::assertCount(1, $this->calls);
        self::assertSame(PaymentStatus::Cancelled->value, $this->statusOf($payment));
    }

    public function testADeclinedCardSendsTheCustomerBackToChooseAnother(): void
    {
        $payment = $this->payment(self::OPENED);

        $this->assertSentToPayPal($payment, new JsonMockResponse(['status' => 'APPROVED']), $this->refusal('INSTRUMENT_DECLINED'));
        $first = $this->calls[1]['headers'];
        self::assertSame(PaymentStatus::New->value, $this->statusOf($payment));

        $this->action(new JsonMockResponse(['status' => 'APPROVED']), $this->completed('COMPLETED'))->execute($this->capture($payment));

        self::assertSame(PaymentStatus::Captured->value, $this->statusOf($payment));
        // Under the same request id PayPal would repeat the refusal.
        self::assertNotSame($this->requestId($first), $this->requestId($this->calls[3]['headers']));
    }

    /**
     * The money may have been taken: the customer is never told it failed.
     */
    public function testNoAnswerToTheCaptureLeavesThePaymentPending(): void
    {
        $payment = $this->payment(self::OPENED);

        $this->action(
            new JsonMockResponse(['status' => 'APPROVED']),
            new MockResponse('', ['error' => 'timeout']),
            new MockResponse('', ['error' => 'timeout']),
        )->execute($this->capture($payment));

        self::assertSame(PaymentStatus::Pending->value, $this->statusOf($payment));
    }

    public function testNoAnswerToTheCaptureIsSettledByTheOrder(): void
    {
        $payment = $this->payment(self::OPENED);

        $this->action(
            new JsonMockResponse(['status' => 'APPROVED']),
            new MockResponse('', ['error' => 'timeout']),
            $this->completed('COMPLETED'),
        )->execute($this->capture($payment));

        self::assertSame(PaymentStatus::Captured->value, $this->statusOf($payment));
    }

    public function testARefusalFailsThePaymentWithItsReason(): void
    {
        $payment = $this->payment(self::OPENED);

        $this->action(new JsonMockResponse(['status' => 'APPROVED']), $this->refusal('TRANSACTION_REFUSED'))->execute($this->capture($payment));

        self::assertSame(PaymentStatus::Failed->value, $this->statusOf($payment));
        self::assertStringContainsString('Because TRANSACTION_REFUSED', (string) $payment->getMessage());
    }

    private function assertSentToPayPal(Payment $payment, JsonMockResponse ...$responses): void
    {
        try {
            $this->action(...$responses)->execute($this->capture($payment));
            self::fail('Expected a redirect to PayPal.');
        } catch (HttpRedirect $redirect) {
            self::assertSame(self::APPROVAL, $redirect->getUrl());
        }
    }

    private function completed(string $capture): JsonMockResponse
    {
        return new JsonMockResponse([
            'status' => 'COMPLETED',
            'purchase_units' => [['payments' => ['captures' => [['id' => 'CAPTURE1', 'status' => $capture]]]]],
        ]);
    }

    private function refusal(string $issue): JsonMockResponse
    {
        return new JsonMockResponse(
            ['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => $issue, 'description' => 'Because ' . $issue]]],
            ['http_code' => 422],
        );
    }

    /**
     * @param list<string> $headers
     */
    private function requestId(array $headers): string
    {
        foreach ($headers as $header) {
            if (str_starts_with($header, 'PayPal-Request-Id: ')) {
                return $header;
            }
        }

        self::fail('No PayPal-Request-Id sent.');
    }

    private function action(MockResponse ...$responses): PayPalCaptureAction
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            if (str_ends_with($url, '/v1/oauth2/token')) {
                return new JsonMockResponse(['access_token' => 'token']);
            }

            $this->calls[] = ['method' => $method, 'url' => $url, 'body' => (string) ($options['body'] ?? ''), 'headers' => $options['headers'] ?? []];

            return array_shift($responses) ?? self::fail('Unexpected call to PayPal: ' . $url);
        });

        $action = new PayPalCaptureAction(
            new PayPalClient($client),
            $this->createStub(EntityManagerInterface::class),
            new IdentityTranslator(),
            new NullLogger(),
        );
        $action->setApi(new PayPalCredentials('id', 'secret', true));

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
        $payment->setCompany(new Company()->setName('Acme'));
        $payment->setInvoice($invoice);
        $payment->setTotalAmount(12005);
        $payment->setCurrencyCode('EUR');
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
        new PayPalStatusAction()->execute($status);

        return (string) $status->getValue();
    }
}
