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

use function preg_match;

/**
 * Tells Stripe from the other suppliers, by name: its invoice may be for the
 * fees already counted on each payment.
 *
 * The page asks the same in stripe-fees-controller.ts.
 */
final class StripeSupplier
{
    public static function isNamedIn(?string $name): bool
    {
        return 1 === preg_match('/\bstripe\b/i', (string) $name);
    }
}
