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

/**
 * The company's own Stripe secret key, as typed in its payment settings:
 * what the gateway's actions call Stripe with.
 */
final readonly class StripeKeys
{
    public function __construct(
        public string $secretKey,
    ) {
    }
}
