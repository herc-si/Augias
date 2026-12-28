<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\PaymentBundle\Stripe;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use function http_build_query;
use function is_array;
use function is_string;
use function rawurlencode;
use function sprintf;
use function trim;

/**
 * The three calls a hosted payment needs, with the company's key: open a
 * Checkout Session, read it back, close it. Stripe's REST API called
 * directly, as StripeApi does for the subscriptions: the stripe/stripe-php
 * installed is far behind the API.
 *
 * For a connected account, the platform's key acts in its name
 * (Stripe-Account): the payment is a direct charge, made on the company's
 * account, which pays Stripe's fees; no application fee is taken.
 *
 * @see \Augias\PaymentBundle\Tests\Stripe\StripeCaptureActionTest
 */
final readonly class StripeCheckoutClient
{
    public const string API_VERSION = '2024-06-20';

    private const string BASE_URI = 'https://api.stripe.com/v1/';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'AUGIAS_STRIPE_CONNECT_KEY')]
        private string $platformKey = '',
    ) {
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<string, mixed>
     */
    public function createSession(StripeKeys $keys, array $parameters, string $idempotencyKey): array
    {
        return $this->request($keys, 'POST', 'checkout/sessions', [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded', 'Idempotency-Key' => $idempotencyKey],
            'body' => http_build_query($parameters),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function session(StripeKeys $keys, string $id): array
    {
        return $this->request($keys, 'GET', 'checkout/sessions/' . rawurlencode($id), []);
    }

    /**
     * @return array<string, mixed>
     */
    public function expireSession(StripeKeys $keys, string $id): array
    {
        return $this->request($keys, 'POST', 'checkout/sessions/' . rawurlencode($id) . '/expire', []);
    }

    /**
     * The payment, with the fee Stripe kept on it.
     *
     * @return array<string, mixed>
     */
    public function paymentIntent(StripeKeys $keys, string $id): array
    {
        return $this->request($keys, 'GET', 'payment_intents/' . rawurlencode($id) . '?expand[]=latest_charge.balance_transaction', []);
    }

    /**
     * Gives money back on the card. The key has to allow it: writing charges
     * and refunds, which taking a payment does not need.
     *
     * @return array<string, mixed>
     */
    public function refund(StripeKeys $keys, string $paymentIntent, int $amount, string $idempotencyKey): array
    {
        return $this->request($keys, 'POST', 'refunds', [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded', 'Idempotency-Key' => $idempotencyKey],
            'body' => http_build_query(['payment_intent' => $paymentIntent, 'amount' => $amount]),
        ]);
    }

    /**
     * What Stripe answers this key, nothing created: one session listed (to
     * read), and one asked for without its parameters (to write), which
     * Stripe turns down as incomplete only when the key may create one.
     *
     * @return array{read: int, write: int, write_code: string|null, message: string|null}
     *
     * @throws RuntimeException when Stripe cannot be reached
     */
    public function probe(StripeKeys $keys): array
    {
        $options = ['auth_bearer' => $keys->secretKey, 'headers' => ['Stripe-Version' => self::API_VERSION], 'timeout' => 10];

        try {
            $read = $this->httpClient->request('GET', self::BASE_URI . 'checkout/sessions?limit=1', $options);
            $readStatus = $read->getStatusCode();
            $readError = $read->toArray(false)['error'] ?? null;

            if ($readStatus >= 300) {
                return ['read' => $readStatus, 'write' => 0, 'write_code' => null, 'message' => is_array($readError) && is_string($readError['message'] ?? null) ? $readError['message'] : null];
            }

            $write = $this->httpClient->request('POST', self::BASE_URI . 'checkout/sessions', [...$options, 'headers' => [...$options['headers'], 'Content-Type' => 'application/x-www-form-urlencoded'], 'body' => '']);
            $error = $write->toArray(false)['error'] ?? null;

            return [
                'read' => $readStatus,
                'write' => $write->getStatusCode(),
                'write_code' => is_array($error) && is_string($error['code'] ?? null) ? $error['code'] : null,
                'message' => is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : null,
            ];
        } catch (ExceptionInterface $e) {
            throw new RuntimeException('Stripe could not be reached: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function request(StripeKeys $keys, string $method, string $path, array $options): array
    {
        $options['auth_bearer'] = $keys->secretKey;
        $options['headers'] = [...($options['headers'] ?? []), 'Stripe-Version' => self::API_VERSION];

        if ($keys->connectedAccount !== null) {
            $platformKey = trim($this->platformKey);

            if ($platformKey === '') {
                throw new RuntimeException('Stripe Connect is no longer set up on this deployment.');
            }

            $options['auth_bearer'] = $platformKey;
            $options['headers']['Stripe-Account'] = $keys->connectedAccount;
        }

        try {
            $response = $this->httpClient->request($method, self::BASE_URI . $path, $options);
            $data = $response->toArray(false);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            throw new RuntimeException(sprintf('Stripe %s %s failed: %s', $method, $path, $e->getMessage()), 0, $e);
        }

        if ($status >= 300) {
            $message = is_array($data['error'] ?? null) && is_string($data['error']['message'] ?? null) ? $data['error']['message'] : 'no message';

            $code = is_array($data['error'] ?? null) && is_string($data['error']['code'] ?? null) ? $data['error']['code'] : null;

            throw new StripeApiException(sprintf('Stripe %s %s failed (HTTP %d): %s', $method, $path, $status, $message), $status, $code);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }
}
