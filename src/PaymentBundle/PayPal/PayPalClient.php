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

namespace Augias\PaymentBundle\PayPal;

use JsonException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use function in_array;
use function is_array;
use function is_string;
use function json_encode;
use function rawurlencode;
use function sprintf;

/**
 * PayPal's Orders v2 API, with the company's credentials: open an order, read
 * it back, take the money once the customer has approved it.
 *
 * @see https://developer.paypal.com/docs/api/orders/v2/
 * @see \Augias\PaymentBundle\Tests\PayPal\PayPalCaptureActionTest
 */
final readonly class PayPalClient
{
    private const string LIVE = 'https://api-m.paypal.com';

    private const string SANDBOX = 'https://api-m.sandbox.paypal.com';

    /**
     * Answers in the 400s that do not say the call was turned down for good.
     */
    private const array UNDECIDED = [408, 409, 429];

    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    /**
     * @param array<string, mixed> $order
     *
     * @return array<string, mixed>
     */
    public function createOrder(PayPalCredentials $credentials, array $order, string $requestId): array
    {
        return $this->call($credentials, 'POST', '/v2/checkout/orders', $order, $requestId);
    }

    /**
     * @return array<string, mixed>
     */
    public function order(PayPalCredentials $credentials, string $id): array
    {
        return $this->call($credentials, 'GET', '/v2/checkout/orders/' . rawurlencode($id));
    }

    /**
     * Takes the money of an approved order. Sent again with the same request
     * id, PayPal gives its first answer and takes nothing more.
     *
     * @return array<string, mixed>
     */
    public function captureOrder(PayPalCredentials $credentials, string $id, string $requestId): array
    {
        return $this->call($credentials, 'POST', '/v2/checkout/orders/' . rawurlencode($id) . '/capture', [], $requestId);
    }

    /**
     * @return array<string, mixed>
     */
    public function capture(PayPalCredentials $credentials, string $id): array
    {
        return $this->call($credentials, 'GET', '/v2/payments/captures/' . rawurlencode($id));
    }

    /**
     * Whether these credentials get a token and may reach the orders, nothing
     * created: an order that cannot exist is asked for, which PayPal says it
     * does not find only to an application allowed to read orders.
     *
     * @throws PayPalException when the token or the orders are refused, or PayPal cannot be reached
     */
    public function probe(PayPalCredentials $credentials): void
    {
        try {
            $this->order($credentials, 'AUGIAS-CONNECTION-TEST');
        } catch (PayPalException $e) {
            if (in_array($e->issue, ['RESOURCE_NOT_FOUND', 'INVALID_RESOURCE_ID'], true)) {
                return;
            }

            throw $e;
        }
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function call(PayPalCredentials $credentials, string $method, string $path, ?array $body = null, ?string $requestId = null): array
    {
        $headers = ['Content-Type' => 'application/json', 'Prefer' => 'return=representation'];

        if (null !== $requestId) {
            $headers['PayPal-Request-Id'] = $requestId;
        }

        $options = ['auth_bearer' => $this->accessToken($credentials), 'headers' => $headers];

        if (null !== $body) {
            try {
                $options['body'] = [] === $body ? '{}' : json_encode($body, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new PayPalException(sprintf('PayPal %s %s not sent: %s', $method, $path, $e->getMessage()), refused: true, previous: $e);
            }
        }

        return $this->request($credentials, $method, $path, $options);
    }

    private function accessToken(PayPalCredentials $credentials): string
    {
        try {
            $token = $this->request($credentials, 'POST', '/v1/oauth2/token', [
                'auth_basic' => [$credentials->clientId, $credentials->clientSecret],
                'body' => ['grant_type' => 'client_credentials'],
            ])['access_token'] ?? null;
        } catch (PayPalException $e) {
            // Whatever became of this call, the one it was for was not made.
            throw new PayPalException($e->getMessage(), $e->issue, true, $e);
        }

        if (! is_string($token)) {
            throw new PayPalException('PayPal gave no access token.', refused: true);
        }

        return $token;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function request(PayPalCredentials $credentials, string $method, string $path, array $options): array
    {
        try {
            $response = $this->httpClient->request($method, ($credentials->sandbox ? self::SANDBOX : self::LIVE) . $path, $options);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            throw new PayPalException(sprintf('PayPal %s %s failed: %s', $method, $path, $e->getMessage()), previous: $e);
        }

        if ($status >= 300) {
            $detail = is_array($data['details'] ?? null) && is_array($data['details'][0] ?? null) ? $data['details'][0] : [];
            $issue = $detail['issue'] ?? $data['name'] ?? $data['error'] ?? null;
            $message = $detail['description'] ?? $data['message'] ?? $data['error_description'] ?? null;

            throw new PayPalException(
                sprintf('PayPal %s %s failed (HTTP %d): %s', $method, $path, $status, is_string($message) ? $message : 'no message'),
                is_string($issue) ? $issue : null,
                $status < 500 && ! in_array($status, self::UNDECIDED, true),
            );
        }

        /** @var array<string, mixed> $data */
        return $data;
    }
}
