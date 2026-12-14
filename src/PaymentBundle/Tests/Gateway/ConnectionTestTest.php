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

namespace Augias\PaymentBundle\Tests\Gateway;

use Augias\PaymentBundle\Gateway\ConnectionTest;
use Augias\PaymentBundle\Gateway\ConnectionTestResult;
use Augias\PaymentBundle\PayPal\PayPalClient;
use Augias\PaymentBundle\PayPal\PayPalGatewayFactory;
use Augias\PaymentBundle\Stripe\StripeCheckoutClient;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * « Un petit bouton test pour voir si le paramétrage est ok pour Stripe et
 * PayPal » (Rémi, 14/12/2026): the keys checked with the provider, nothing
 * created there.
 */
#[CoversClass(ConnectionTest::class)]
#[CoversClass(ConnectionTestResult::class)]
#[CoversClass(StripeCheckoutClient::class)]
#[CoversClass(PayPalClient::class)]
final class ConnectionTestTest extends TestCase
{
    /**
     * @param list<MockResponse> $responses
     */
    #[DataProvider('stripeAnswers')]
    public function testStripe(string $key, array $responses, string $level, string $message): void
    {
        $client = new MockHttpClient($responses);
        $result = $this->tester($client)->run(StripeGatewayFactory::NAME, ['secret_key' => $key]);

        self::assertSame($level, $result->level);
        self::assertSame('payment.connection_test.' . $message, $result->message);
    }

    /**
     * @return iterable<string, array{string, list<MockResponse>, string, string}>
     */
    public static function stripeAnswers(): iterable
    {
        $listed = new JsonMockResponse(['object' => 'list', 'data' => []]);
        $incomplete = new JsonMockResponse(['error' => ['type' => 'invalid_request_error', 'code' => 'parameter_missing', 'param' => 'success_url']], ['http_code' => 400]);

        yield 'a live restricted key that may create sessions' => ['rk_live_abc', [$listed, $incomplete], ConnectionTestResult::SUCCESS, 'stripe.live'];
        yield 'a test key' => ['sk_test_abc', [$listed, $incomplete], ConnectionTestResult::WARNING, 'stripe.test'];
        yield 'a wrong key' => ['sk_live_wrong', [new JsonMockResponse(['error' => ['type' => 'invalid_request_error']], ['http_code' => 401])], ConnectionTestResult::DANGER, 'stripe.invalid'];
        yield 'a restricted key that may only read' => ['rk_live_abc', [$listed, new JsonMockResponse(['error' => ['code' => 'more_permissions_required']], ['http_code' => 403])], ConnectionTestResult::DANGER, 'stripe.denied'];
        yield 'the publishable key' => ['pk_live_abc', [], ConnectionTestResult::DANGER, 'stripe.publishable'];
        yield 'not a key' => ['abc', [], ConnectionTestResult::DANGER, 'stripe.format'];
        yield 'nothing typed' => ['', [], ConnectionTestResult::DANGER, 'missing'];
        yield 'Stripe out of reach' => ['sk_live_abc', [new MockResponse(info: ['error' => 'timeout'])], ConnectionTestResult::DANGER, 'unreachable'];
    }

    public function testNothingIsCreatedAtStripe(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['body'] ?? ''];

            return $method === 'GET'
                ? new JsonMockResponse(['data' => []])
                : new JsonMockResponse(['error' => ['code' => 'parameter_missing']], ['http_code' => 400]);
        });

        $this->tester($client)->run(StripeGatewayFactory::NAME, ['secret_key' => 'sk_live_abc']);

        self::assertSame('GET', $requests[0][0]);
        // Asked for without a single parameter: refused, never made.
        self::assertSame(['POST', 'https://api.stripe.com/v1/checkout/sessions', ''], $requests[1]);
        self::assertCount(2, $requests);
    }

    /**
     * @param list<MockResponse> $responses
     */
    #[DataProvider('payPalAnswers')]
    public function testPayPal(bool $sandbox, array $responses, string $level, string $message): void
    {
        $result = $this->tester(new MockHttpClient($responses))->run(PayPalGatewayFactory::NAME, ['client_id' => 'id', 'client_secret' => 'secret', 'sandbox' => $sandbox]);

        self::assertSame($level, $result->level);
        self::assertSame('payment.connection_test.' . $message, $result->message);
    }

    /**
     * @return iterable<string, array{bool, list<MockResponse>, string, string}>
     */
    public static function payPalAnswers(): iterable
    {
        $token = new JsonMockResponse(['access_token' => 'token']);
        $notFound = new JsonMockResponse(['name' => 'RESOURCE_NOT_FOUND', 'details' => [['issue' => 'INVALID_RESOURCE_ID']]], ['http_code' => 404]);

        yield 'live credentials' => [false, [$token, $notFound], ConnectionTestResult::SUCCESS, 'paypal.live'];
        yield 'sandbox credentials' => [true, [$token, $notFound], ConnectionTestResult::WARNING, 'paypal.sandbox'];
        yield 'sandbox credentials in live mode' => [false, [new JsonMockResponse(['error' => 'invalid_client', 'error_description' => 'Client Authentication failed'], ['http_code' => 401])], ConnectionTestResult::DANGER, 'paypal.invalid_live'];
        yield 'an app without payments' => [false, [$token, new JsonMockResponse(['name' => 'NOT_AUTHORIZED'], ['http_code' => 403])], ConnectionTestResult::DANGER, 'paypal.denied'];
        yield 'PayPal out of reach' => [false, [new MockResponse(info: ['error' => 'timeout'])], ConnectionTestResult::DANGER, 'unreachable'];
    }

    public function testMissingPayPalCredentials(): void
    {
        $result = $this->tester(new MockHttpClient([]))->run(PayPalGatewayFactory::NAME, ['client_id' => 'id', 'client_secret' => ' ']);

        self::assertSame('payment.connection_test.missing', $result->message);
    }

    public function testOnlyStripeAndPayPalAreTested(): void
    {
        $tester = $this->tester(new MockHttpClient([]));

        self::assertTrue($tester->supports(StripeGatewayFactory::NAME));
        self::assertTrue($tester->supports(PayPalGatewayFactory::NAME));
        self::assertFalse($tester->supports('offline'));
        self::assertFalse($tester->supports(null));
    }

    private function tester(MockHttpClient $client): ConnectionTest
    {
        return new ConnectionTest(new StripeCheckoutClient($client), new PayPalClient($client));
    }
}
