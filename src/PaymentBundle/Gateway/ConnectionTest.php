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

namespace Augias\PaymentBundle\Gateway;

use const FILTER_VALIDATE_BOOLEAN;
use Augias\PaymentBundle\PayPal\PayPalClient;
use Augias\PaymentBundle\PayPal\PayPalCredentials;
use Augias\PaymentBundle\PayPal\PayPalException;
use Augias\PaymentBundle\PayPal\PayPalGatewayFactory;
use Augias\PaymentBundle\Stripe\StripeCheckoutClient;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;
use Augias\PaymentBundle\Stripe\StripeKeys;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Throwable;
use function filter_var;
use function in_array;
use function is_scalar;
use function preg_match;
use function trim;

/**
 * Whether the keys of an online payment method work, checked with the
 * provider and nothing created: no payment, no session, no order.
 *
 * Asked by Rémi (03/12/2026, then 14/12/2026): a wrong key, or a restricted
 * Stripe key without the right to create Checkout Sessions, showed only when
 * the first client tried to pay.
 *
 * @see \Augias\PaymentBundle\Tests\Gateway\ConnectionTestTest
 */
final readonly class ConnectionTest
{
    public function __construct(
        private StripeCheckoutClient $stripe,
        private PayPalClient $payPal,
    ) {
    }

    public function supports(?string $factory): bool
    {
        return in_array($factory, [StripeGatewayFactory::NAME, PayPalGatewayFactory::NAME], true);
    }

    /**
     * @param array<string, mixed> $config the method's settings, as the form holds them
     */
    public function run(string $factory, array $config): ConnectionTestResult
    {
        return match ($factory) {
            StripeGatewayFactory::NAME => $this->stripe(self::text($config['secret_key'] ?? null)),
            PayPalGatewayFactory::NAME => $this->payPal(self::text($config['client_id'] ?? null), self::text($config['client_secret'] ?? null), filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOLEAN)),
            default => ConnectionTestResult::failed('unsupported'),
        };
    }

    private function stripe(string $key): ConnectionTestResult
    {
        if ($key === '') {
            return ConnectionTestResult::failed('missing');
        }

        if (preg_match('/^pk_(live|test)_/', $key) === 1) {
            return ConnectionTestResult::failed('stripe.publishable');
        }

        if (preg_match('/^(sk|rk)_(live|test)_\S+$/', $key, $match) !== 1) {
            return ConnectionTestResult::failed('stripe.format');
        }

        $live = $match[2] === 'live';

        try {
            $answer = $this->stripe->probe(new StripeKeys($key));
        } catch (RuntimeException) {
            return ConnectionTestResult::failed('unreachable', ['%provider%' => 'Stripe']);
        }

        return match (true) {
            $answer['read'] === 401 || $answer['write'] === 401 => ConnectionTestResult::failed('stripe.invalid'),
            $answer['read'] === 403 || $answer['write'] === 403 => ConnectionTestResult::failed('stripe.denied'),
            $answer['read'] >= 300 => ConnectionTestResult::failed('unexpected', ['%provider%' => 'Stripe', '%detail%' => (string) $answer['message']]),
            // Turned down for its missing parameters: the key may create sessions.
            $answer['write'] === 400 && $answer['write_code'] === 'parameter_missing' => $live ? ConnectionTestResult::passed('stripe.live') : ConnectionTestResult::warned('stripe.test'),
            default => ConnectionTestResult::failed('unexpected', ['%provider%' => 'Stripe', '%detail%' => (string) ($answer['message'] ?? $answer['write'])]),
        };
    }

    private function payPal(string $clientId, string $secret, bool $sandbox): ConnectionTestResult
    {
        if ($clientId === '' || $secret === '') {
            return ConnectionTestResult::failed('missing');
        }

        try {
            $this->payPal->probe(new PayPalCredentials($clientId, $secret, $sandbox));
        } catch (PayPalException $e) {
            return match (true) {
                in_array($e->issue, ['invalid_client', 'invalid_grant', 'unauthorized_client'], true) => ConnectionTestResult::failed($sandbox ? 'paypal.invalid_sandbox' : 'paypal.invalid_live'),
                in_array($e->issue, ['NOT_AUTHORIZED', 'PERMISSION_DENIED', 'AUTHORIZATION_ERROR'], true) => ConnectionTestResult::failed('paypal.denied'),
                ! $e->refused || self::unreached($e) => ConnectionTestResult::failed('unreachable', ['%provider%' => 'PayPal']),
                default => ConnectionTestResult::failed('unexpected', ['%provider%' => 'PayPal', '%detail%' => (string) ($e->issue ?? $e->getMessage())]),
            };
        }

        return $sandbox ? ConnectionTestResult::warned('paypal.sandbox') : ConnectionTestResult::passed('paypal.live');
    }

    /**
     * Whether the call never reached PayPal: the token's is said refused
     * whatever became of it, its cause tells.
     */
    private static function unreached(Throwable $e): bool
    {
        for (; $e instanceof Throwable; $e = $e->getPrevious()) {
            if ($e instanceof TransportExceptionInterface) {
                return true;
            }
        }

        return false;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
