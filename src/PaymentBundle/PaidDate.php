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

namespace Augias\PaymentBundle;

use DateTimeImmutable;

/**
 * The day a payment came in, as given to the API or the MCP server: the date
 * the books record. The form asks it the same way (« Payé le »).
 *
 * @see \Augias\PaymentBundle\Tests\PaidDateTest
 */
final class PaidDate
{
    /**
     * Today when nothing is given. Null when the value is not a YYYY-MM-DD
     * date, or is later than today: money that has not come in yet cannot
     * have been paid.
     */
    public static function parse(?string $value, DateTimeImmutable $today): ?DateTimeImmutable
    {
        $today = $today->setTime(0, 0);

        if ($value === null || trim($value) === '') {
            return $today;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value), $today->getTimezone());

        if (! $date instanceof DateTimeImmutable || $date->format('Y-m-d') !== trim($value)) {
            return null;
        }

        return $date > $today ? null : $date;
    }
}
