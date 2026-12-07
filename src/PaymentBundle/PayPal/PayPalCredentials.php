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

/**
 * The company's own PayPal REST application, as typed in its payment
 * settings: what the gateway's actions call PayPal with.
 */
final readonly class PayPalCredentials
{
    public function __construct(
        public string $clientId,
        public string $clientSecret,
        public bool $sandbox = false,
    ) {
    }
}
