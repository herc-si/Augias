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

namespace Augias\CoreBundle\Twig\Extension;

use Locale;
use Override;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Extra\Intl\IntlExtension;
use Twig\TwigFilter;
use function preg_replace;
use function str_starts_with;

/**
 * French writes the first of the month "1er": ICU gives "1 janvier 2027"
 * (Rémi, 01/12/2026, on the cancellation page). The Intl extension's
 * format_date and format_datetime are taken over — this extension is
 * registered after it, and Twig keeps the last filter of a name — and the
 * day is put right in French; any other language is left as ICU writes it.
 *
 * @see \Augias\CoreBundle\Tests\Twig\Extension\FrenchFirstOfMonthExtensionTest
 */
final class FrenchFirstOfMonthExtension extends AbstractExtension
{
    /**
     * @return list<TwigFilter>
     */
    #[Override]
    public function getFilters(): array
    {
        return [
            new TwigFilter('format_date', $this->formatDate(...), ['needs_environment' => true]),
            new TwigFilter('format_datetime', $this->formatDateTime(...), ['needs_environment' => true]),
        ];
    }

    public function formatDate(Environment $env, mixed $date, ?string $dateFormat = null, string $pattern = '', mixed $timezone = null, ?string $calendar = null, ?string $locale = null): string
    {
        return self::firstOfMonth($env->getExtension(IntlExtension::class)->formatDate($env, $date, $dateFormat, $pattern, $timezone, $calendar, $locale), $locale);
    }

    public function formatDateTime(Environment $env, mixed $date, ?string $dateFormat = null, ?string $timeFormat = null, string $pattern = '', mixed $timezone = null, ?string $calendar = null, ?string $locale = null): string
    {
        return self::firstOfMonth($env->getExtension(IntlExtension::class)->formatDateTime($env, $date, $dateFormat, $timeFormat, $pattern, $timezone, $calendar, $locale), $locale);
    }

    /**
     * "1 janvier 2027" → "1er janvier 2027", "vendredi 1 janv." → "vendredi
     * 1er janv."; "11 janvier", "21/01/2027" and other languages unchanged.
     */
    public static function firstOfMonth(string $formatted, ?string $locale = null): string
    {
        if (! str_starts_with($locale ?? Locale::getDefault(), 'fr')) {
            return $formatted;
        }

        return (string) preg_replace('/(?<!\S)1(?=\h\p{L})/u', '1er', $formatted);
    }
}
