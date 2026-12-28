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

use Augias\PaymentBundle\Entity\PaymentMethod;
use function trim;

/**
 * Whose Stripe account the gateway's actions call: the company's own secret
 * key, as typed in its payment settings, or the account it opened from
 * Augias ({@see StripeConnector}), reached with the platform's key.
 */
final readonly class StripeKeys
{
    public function __construct(
        public string $secretKey,
        public ?string $connectedAccount = null,
    ) {
    }

    /**
     * Null when the method is not Stripe's, or has neither a key nor an account.
     */
    public static function of(?PaymentMethod $method): ?self
    {
        if (! $method instanceof PaymentMethod || StripeGatewayFactory::NAME !== $method->getFactoryName()) {
            return null;
        }

        $account = StripeConnector::accountOf($method);
        $key = trim((string) ($method->getConfig()['secret_key'] ?? ''));

        return null === $account && '' === $key ? null : new self($key, $account);
    }
}
