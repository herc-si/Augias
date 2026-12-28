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

use RuntimeException;

/**
 * Stripe could not be reached, or turned a Connect call down. Its message is
 * for the logs: it may name the platform's account.
 */
final class StripeConnectException extends RuntimeException
{
}
