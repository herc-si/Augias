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

use DateInterval;

/**
 * The unit an operator counts offered time in. A month is a calendar month,
 * as Stripe counts one: offered on 31 January, it ends on 28 February.
 */
enum GiftUnit: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    /**
     * The most of each unit one gift may hold: two years, Stripe's own limit
     * on how far a billing date can be pushed.
     */
    public function maximum(): int
    {
        return match ($this) {
            self::Day => 730,
            self::Week => 104,
            self::Month => 24,
        };
    }

    public function interval(int $amount): DateInterval
    {
        return new DateInterval(match ($this) {
            self::Day => 'P' . $amount . 'D',
            self::Week => 'P' . ($amount * 7) . 'D',
            self::Month => 'P' . $amount . 'M',
        });
    }
}
