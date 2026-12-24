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

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use function is_array;
use function is_string;
use function preg_match;
use function rawurlencode;
use function sprintf;
use function trim;

/**
 * Stripe Connect as this deployment uses it: a company opens its own Stripe
 * account on Stripe's pages, and is paid there directly.
 *
 * The account is the company's: it pays Stripe's fees, Stripe answers for a
 * negative balance, the deployment takes no commission and never holds the
 * money. Those responsibilities are only offered with direct charges, which
 * is what {@see StripeCheckoutClient} makes for a connected account.
 *
 * The key is the platform's, kept apart from the one that collects the
 * subscriptions so that each can be given its own rights. Empty, the
 * deployment offers no connection and companies type their own key.
 *
 * @see \Augias\PaymentBundle\Tests\Functional\StripeConnectTest
 */
final readonly class StripeConnectClient
{
    /** Accounts v2, which the version pinned for Checkout does not have. */
    public const string API_VERSION = '2026-12-16.endive';

    private const string BASE_URI = 'https://api.stripe.com/v2/core/';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'AUGIAS_STRIPE_CONNECT_KEY')]
        private string $platformKey = '',
    ) {
    }

    public function isAvailable(): bool
    {
        return trim($this->platformKey) !== '';
    }

    public function isLive(): bool
    {
        return preg_match('/^(sk|rk)_live_/', trim($this->platformKey)) === 1;
    }

    /**
     * An Express account: its owner signs in with a phone number and a code.
     * With the full dashboard Stripe asks for a password and a second factor
     * before anything else, where the first real try was given up (24/12/2026). Stripe lets
     * no one change it afterwards.
     *
     * A French account, paid in euros: Augias sells to companies in France,
     * and Stripe lets no owner change the country afterwards.
     *
     * Nothing else about the company: Stripe turns down a platform based in
     * France that sends a name or an e-mail address itself
     * (account_token_required). The owner types them on Stripe's page.
     *
     * @return string the account's id
     *
     * @throws StripeConnectException
     */
    public function createAccount(string $idempotencyKey): string
    {
        $account = $this->request('POST', 'accounts', [
            'headers' => ['Idempotency-Key' => $idempotencyKey],
            'json' => [
                'dashboard' => 'express',
                'identity' => ['country' => 'fr'],
                'configuration' => ['merchant' => ['capabilities' => ['card_payments' => ['requested' => true]]]],
                'defaults' => [
                    'currency' => 'eur',
                    'responsibilities' => ['fees_collector' => 'stripe', 'losses_collector' => 'stripe'],
                ],
            ],
        ]);

        return is_string($account['id'] ?? null) ? $account['id'] : throw new StripeConnectException('Stripe opened an account without an id.');
    }

    /**
     * Stripe's page where the owner of the account fills in what is missing.
     * It works once, for a few minutes.
     *
     * @throws StripeConnectException
     */
    public function onboardingUrl(string $account, string $returnUrl, string $refreshUrl): string
    {
        return $this->link($account, 'account_onboarding', [
            'collection_options' => ['fields' => 'eventually_due'],
            'return_url' => $returnUrl,
            'refresh_url' => $refreshUrl,
        ]);
    }

    /**
     * The account's dashboard at Stripe: payments, refunds, disputes, bank
     * account. It works once too.
     *
     * @throws StripeConnectException
     */
    public function dashboardUrl(string $account, string $refreshUrl): string
    {
        return $this->link($account, 'account_dashboard', ['refresh_url' => $refreshUrl]);
    }

    /**
     * Whether the account can take card payments now.
     *
     * @throws StripeConnectException
     */
    public function takesCards(string $account): bool
    {
        $data = $this->request('GET', 'accounts/' . rawurlencode($account), ['query' => ['include' => ['configuration.merchant']]]);

        return ($data['configuration']['merchant']['capabilities']['card_payments']['status'] ?? null) === 'active';
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws StripeConnectException
     */
    private function link(string $account, string $useCase, array $options): string
    {
        $link = $this->request('POST', 'account_links', ['json' => [
            'account' => $account,
            'use_case' => ['type' => $useCase, $useCase => $options],
        ]]);

        return is_string($link['url'] ?? null) ? $link['url'] : throw new StripeConnectException('Stripe gave no address to go on to.');
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     *
     * @throws StripeConnectException
     */
    private function request(string $method, string $path, array $options): array
    {
        $options['auth_bearer'] = trim($this->platformKey);
        $options['headers'] = [...($options['headers'] ?? []), 'Stripe-Version' => self::API_VERSION];
        $options['timeout'] = 15;

        try {
            $response = $this->httpClient->request($method, self::BASE_URI . $path, $options);
            $data = $response->toArray(false);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            throw new StripeConnectException(sprintf('Stripe %s %s failed: %s', $method, $path, $e->getMessage()), 0, $e);
        }

        if ($status >= 300) {
            $message = is_array($data['error'] ?? null) && is_string($data['error']['message'] ?? null) ? $data['error']['message'] : 'no message';

            throw new StripeConnectException(sprintf('Stripe %s %s failed (HTTP %d): %s', $method, $path, $status, $message));
        }

        /** @var array<string, mixed> $data */
        return $data;
    }
}
