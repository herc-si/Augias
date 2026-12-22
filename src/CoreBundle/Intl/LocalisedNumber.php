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

namespace Augias\CoreBundle\Intl;

use Locale;
use NumberFormatter;
use function is_numeric;
use function str_replace;

/**
 * Quantities and rates the way the reader writes them: "4,5" and "20 %" in
 * French, where the stored "4.5" and "20.0000%" were printed as they were on
 * the customer's invoice (recette, 22/12/2026).
 *
 * @see \Augias\CoreBundle\Tests\Intl\LocalisedNumberTest
 */
final class LocalisedNumber
{
    /** More than any quantity or rate is stored with: nothing is rounded for display. */
    private const int MAX_DECIMALS = 6;

    /**
     * What is not a number comes back as it is.
     */
    public static function decimal(string $value, ?string $locale = null): string
    {
        return self::format($value, NumberFormatter::DECIMAL, 1, $locale);
    }

    /**
     * @param string $value the rate itself, "20.0000" for 20%
     */
    public static function percentage(string $value, ?string $locale = null): string
    {
        return self::format($value, NumberFormatter::PERCENT, 100, $locale);
    }

    private static function format(string $value, int $style, int $divisor, ?string $locale): string
    {
        if (! is_numeric($value)) {
            return $value;
        }

        $formatter = new NumberFormatter($locale ?? Locale::getDefault(), $style);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, 0);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, self::MAX_DECIMALS);

        // The narrow no-break space is missing from some of the PDF fonts.
        return str_replace("\u{202F}", "\u{00A0}", (string) $formatter->format((float) $value / $divisor));
    }
}
