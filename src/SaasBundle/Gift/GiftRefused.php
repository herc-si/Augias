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

namespace Augias\SaasBundle\Gift;

use RuntimeException;

/**
 * Time that cannot be offered to this subscription as it stands. The message
 * is a translation key of the console's, saying why and what to do instead.
 */
final class GiftRefused extends RuntimeException
{
    public const string AMOUNT = 'gift.error.amount';

    public const string NO_SUBSCRIPTION = 'gift.error.no_subscription';

    public const string COVERED = 'gift.error.covered';

    public const string NO_END = 'gift.error.no_end';

    public const string CANCELLED = 'gift.error.cancelled';

    public const string BILLING_STATE = 'gift.error.billing_state';

    public const string TOO_LONG = 'gift.error.too_long';

    public const string STRIPE = 'gift.error.stripe';
}
