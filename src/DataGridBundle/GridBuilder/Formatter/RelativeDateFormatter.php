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

namespace Augias\DataGridBundle\GridBuilder\Formatter;

use Augias\CoreBundle\Intl\LocalisedDate;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\RelativeDateColumn;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Exception;
use Locale;
use function htmlspecialchars;
use function mb_strtolower;
use function sprintf;

/**
 * Formats dates as relative time (e.g., "3 days ago", "in 2 hours").
 *
 * Output:
 *   <time class="datagrid-relative-date" datetime="2026-01-01T10:00:00Z" title="01 Jan 2026">3 days ago</time>
 * @see \Augias\DataGridBundle\Tests\GridBuilder\Formatter\RelativeDateFormatterTest
 */
final class RelativeDateFormatter implements FormatterInterface
{
    public function __construct(
        private readonly LocalisedDate $dates,
    ) {
    }

    public function format(Column $column, mixed $value): string
    {
        if (! $column instanceof RelativeDateColumn) {
            return (string) $value;
        }

        if ($value === null) {
            return '';
        }

        // Convert to DateTimeInterface if needed
        if (! $value instanceof DateTimeInterface) {
            try {
                $value = new CarbonImmutable((string) $value);
            } catch (Exception) {
                return (string) $value;
            }
        }

        $value = CarbonImmutable::instance($value);

        $now = CarbonImmutable::now();
        $diff = $value->diff($now);

        $absoluteDate = $this->dates->format($value, $column->getAbsoluteWidth());
        $isoDate = $value->format(DateTimeInterface::ATOM);

        // If beyond threshold, show absolute date
        if ($diff->days > $column->getThreshold()) {
            return sprintf(
                '<time datetime="%s" title="%s">%s</time>',
                htmlspecialchars($isoDate, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($absoluteDate, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($absoluteDate, ENT_QUOTES, 'UTF-8')
            );
        }

        return sprintf(
            '<time class="datagrid-relative-date" datetime="%s" title="%s">%s</time>',
            htmlspecialchars($isoDate, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($absoluteDate, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($this->relative($value, $now), ENT_QUOTES, 'UTF-8')
        );
    }

    /**
     * A day without a time is counted in days: read as midnight, a purchase
     * received today came out as « il y a 22 heures » (25/12/2026).
     */
    private function relative(CarbonImmutable $value, CarbonImmutable $now): string
    {
        $locale = Locale::getDefault();

        if ($value->format('H:i:s') !== '00:00:00') {
            return $value->diff($now)->locale($locale)->forHumans(syntax: CarbonInterface::DIFF_RELATIVE_TO_NOW, parts: 1);
        }

        $today = CarbonImmutable::parse($now->format('Y-m-d'), $value->getTimezone());

        if ($value->equalTo($today)) {
            return mb_strtolower((string) $value->locale($locale)->getTranslationMessage('diff_today'));
        }

        return $value->locale($locale)->diffForHumans($today, [
            'syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW,
            'options' => CarbonInterface::ONE_DAY_WORDS,
            'parts' => 1,
        ]);
    }
}
