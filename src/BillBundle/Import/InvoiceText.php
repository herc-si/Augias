<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\BillBundle\Import;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use function array_map;
use function array_reverse;
use function explode;
use function implode;
use function mb_strtolower;
use function preg_match;
use function preg_replace;
use function sprintf;
use function str_contains;
use function str_split;
use function strrev;
use function trim;

/**
 * The text of a supplier's invoice, asked whether something is written in it.
 *
 * A model read the invoice: what it says is kept only when the invoice says
 * it too, whichever way amounts and dates are written there.
 *
 * @see \Augias\BillBundle\Tests\Import\InvoiceTextTest
 */
final readonly class InvoiceText
{
    private const array MONTHS = [
        1 => 'jan', 2 => 'f[ée]v|feb', 3 => 'mar', 4 => 'avr|apr', 5 => 'mai|may', 6 => 'juin|jun',
        7 => 'juil|jul', 8 => 'ao[uû]|aug', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'd[ée]c',
    ];

    private string $text;

    public function __construct(string $text)
    {
        // Every kind of space, no-break ones included, as a plain one.
        $this->text = trim((string) preg_replace('/[\s\x{00A0}\x{202F}\x{2009}]+/u', ' ', $text));
    }

    /**
     * A name, or a number such as "F 2026-12": the same letters, whatever the
     * spaces and the case.
     */
    public function has(string $value): bool
    {
        $value = self::packed($value);

        return '' !== $value && str_contains(self::packed($this->text), $value);
    }

    /**
     * Whole words in this order, whatever the punctuation, the line breaks
     * and the case between them.
     */
    public function hasWords(string $value): bool
    {
        $value = self::words($value);

        return '' !== $value && str_contains(' ' . self::words($this->text) . ' ', ' ' . $value . ' ');
    }

    /**
     * 1234.5 is found in "1 234,50", "1.234,50", "1,234.50" and "1234.50";
     * a round 1200 in "1 200" too.
     */
    public function hasAmount(BigDecimal $amount): bool
    {
        [$units, $cents] = explode('.', $amount->abs()->toScale(2, RoundingMode::HalfEven)->__toString());
        $groups = array_map(strrev(...), str_split(strrev($units), 3));
        $integer = implode("[ .,'’]?", array_reverse($groups));
        $decimals = '00' === $cents ? '(?:[.,]00?)?' : ('0' === $cents[1] ? sprintf('[.,]%s0?', $cents[0]) : '[.,]' . $cents);

        return 1 === preg_match(sprintf('/(?<![\d.,])%s%s(?![.,]?\d)/u', $integer, $decimals), $this->text);
    }

    public function hasDate(DateTimeImmutable $date): bool
    {
        $day = '0?' . $date->format('j');
        $month = '0?' . $date->format('n');
        $year = sprintf('(?:%s)?%s', $date->format('Y')[0] . $date->format('Y')[1], $date->format('y'));
        $name = sprintf('(?:%s)\p{L}*\.?', self::MONTHS[(int) $date->format('n')]);

        $patterns = [
            sprintf('%s ?[\/.\-] ?%s ?[\/.\-] ?%s', $day, $month, $year),
            sprintf('%s ?[\/.\-] ?%s ?[\/.\-] ?%s', $month, $day, $year),
            sprintf('%s[\/.\-]%s[\/.\-]%s', $date->format('Y'), $month, $day),
            sprintf('%s(?:er|st|nd|rd|th)?[ \-]%s,?[ \-]%s', $day, $name, $year),
            sprintf('%s %s(?:st|nd|rd|th)?,? %s', $name, $day, $year),
        ];

        return 1 === preg_match(sprintf('/(?<![\d\p{L}])(?:%s)(?!\d)/iu', implode('|', $patterns)), $this->text);
    }

    private static function words(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value)));
    }

    private static function packed(string $value): string
    {
        return mb_strtolower((string) preg_replace('/[\s\x{00A0}\x{202F}\x{2009}]+/u', '', $value));
    }
}
