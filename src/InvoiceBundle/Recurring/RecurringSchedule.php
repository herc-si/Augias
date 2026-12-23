<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\InvoiceBundle\Recurring;

use Augias\CronBundle\Enum\ScheduleRecurringType;
use Augias\InvoiceBundle\Entity\RecurringOptions;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\WeekDay;
use DateTimeImmutable;
use DateTimeInterface;
use Generator;
use IntlDateFormatter;
use NumberFormatter;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_filter;
use function array_map;
use function array_pop;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function max;
use function min;
use function sort;
use function str_starts_with;

/**
 * The days a recurring invoice is issued on, always reckoned from its start
 * date: nothing before it, and "after 3 occurrences" is three invoices.
 *
 * @see \Augias\InvoiceBundle\Tests\Recurring\RecurringScheduleTest
 */
readonly class RecurringSchedule
{
    public function __construct(
        private TranslatorInterface $translator,
        private ClockInterface $clock
    ) {
    }

    /**
     * @return iterable<CarbonInterface>
     */
    public function getNextOccurrences(RecurringOptions $options, int $limit = 10): iterable
    {
        yield from $this->getOccurrences($options, $this->clock->now(), $limit);
    }

    /**
     * The first $limit days of the schedule, from $startDate on.
     *
     * @return iterable<CarbonInterface>
     */
    public function getOccurrences(RecurringOptions $options, ?DateTimeInterface $startDate = null, int $limit = 10): iterable
    {
        $scheduleStart = $this->getStart($options);
        $from = $startDate instanceof DateTimeInterface ? max($scheduleStart, $this->day($startDate)) : $scheduleStart;
        $endType = $options->getEndType();
        $endDate = $endType->isOn() && $options->getEndDate() instanceof DateTimeImmutable ? $this->day($options->getEndDate()) : null;
        $total = $endType->isAfter() ? max(1, $options->getEndOccurrence() ?? 1) : null;

        $rank = 0;
        $found = 0;

        // The rank of an occurrence only matters when they are counted; without
        // that, there is no need to go through the ones already gone.
        foreach ($this->days($options, $scheduleStart, $total === null ? $from : $scheduleStart) as $date) {
            if ($found >= $limit || ($total !== null && $rank >= $total) || ($endDate instanceof CarbonImmutable && $date > $endDate)) {
                return;
            }

            ++$rank;

            if ($date >= $from) {
                ++$found;

                yield $date;
            }
        }
    }

    public function getNextRunDate(RecurringOptions $options): ?CarbonInterface
    {
        foreach ($this->getNextOccurrences($options, 1) as $occurrence) {
            return $occurrence;
        }

        return null;
    }

    public function getEndDate(RecurringOptions $options): ?CarbonInterface
    {
        $endType = $options->getEndType();

        if ($endType->isNever()) {
            return null;
        }

        if ($endType->isOn()) {
            return $options->getEndDate() instanceof DateTimeImmutable ? CarbonImmutable::instance($options->getEndDate()) : null;
        }

        $last = null;

        foreach ($this->getOccurrences($options, limit: max(1, $options->getEndOccurrence() ?? 1)) as $occurrence) {
            $last = $occurrence;
        }

        return $last;
    }

    public function getFrequency(RecurringOptions $options): string
    {
        if (! $options->hasType() || (! $options->getType()->isDaily() && $options->getDays() === [])) {
            return '';
        }

        $start = $this->getStart($options);
        $days = $this->getDays($options, $start);

        return match ($options->getType()) {
            ScheduleRecurringType::DAILY => $this->translator->trans('invoice.recurring.every.day'),
            ScheduleRecurringType::WEEKLY => $this->translator->trans('invoice.recurring.every.week', [
                // 4 January 1970 was a Sunday, the day numbered 0.
                '%days%' => $this->enumerate(array_map(fn (int $day): string => $this->format(CarbonImmutable::create(1970, 1, 4 + $day), 'EEEE'), $days)),
            ]),
            ScheduleRecurringType::MONTHLY => $this->translator->trans('invoice.recurring.every.month', [
                '%days%' => $this->enumerate(array_map($this->ordinal(...), $days)),
            ]),
            ScheduleRecurringType::YEARLY => $this->translator->trans('invoice.recurring.every.year', [
                '%days%' => $this->enumerate(array_map(fn (int $month): string => $this->translator->trans('invoice.recurring.every.day_of_month', [
                    '%day%' => $this->ordinal($start->day),
                    '%month%' => $this->format(CarbonImmutable::create(1970, $month, 1), 'LLLL'),
                ]), $days)),
            ]),
        };
    }

    /**
     * Every day of the schedule without its end, starting with the period
     * (week, month, year) $from is in: the caller stops when it has enough.
     *
     * @return Generator<CarbonImmutable>
     */
    private function days(RecurringOptions $options, CarbonImmutable $start, CarbonImmutable $from): Generator
    {
        $days = $this->getDays($options, $start);

        switch ($options->getType()) {
            case ScheduleRecurringType::DAILY:
            case ScheduleRecurringType::WEEKLY:
                $weekly = $options->getType()->isWeekly();

                for ($date = $from; ; $date = $date->addDay()) {
                    if (! $weekly || in_array($date->dayOfWeek, $days, true)) {
                        yield $date;
                    }
                }

                // no break: the loop only ends with its caller
            case ScheduleRecurringType::MONTHLY:
                for ($month = $from->startOfMonth(); ; $month = $month->addMonth()) {
                    foreach ($days as $day) {
                        // The 31st does not exist in every month.
                        if ($day <= $month->daysInMonth && $month->setDay($day) >= $from) {
                            yield $month->setDay($day);
                        }
                    }
                }

                // no break: the loop only ends with its caller
            case ScheduleRecurringType::YEARLY:
                for ($year = $from->startOfYear(); ; $year = $year->addYear()) {
                    foreach ($days as $monthNumber) {
                        $month = $year->setMonth($monthNumber);
                        // Once in each chosen month, on the day of the start
                        // date, or the last one of a shorter month.
                        $date = $month->setDay(min($start->day, $month->daysInMonth));

                        if ($date >= $from) {
                            yield $date;
                        }
                    }
                }
        }
    }

    /**
     * The chosen days (or months, for a yearly schedule) in calendar order,
     * those of the start date when none is chosen. One that no calendar has,
     * which the API lets through, would be looked for without end.
     *
     * @return list<int>
     */
    private function getDays(RecurringOptions $options, CarbonImmutable $start): array
    {
        [$first, $last, $default] = match ($options->getType()) {
            ScheduleRecurringType::DAILY => [0, 0, 0],
            ScheduleRecurringType::WEEKLY => [0, 6, $start->dayOfWeek],
            ScheduleRecurringType::MONTHLY => [1, 31, $start->day],
            ScheduleRecurringType::YEARLY => [1, 12, $start->month],
        };

        $days = array_map(static fn (int | WeekDay $day): int => $day instanceof WeekDay ? $day->value : $day, $options->getDays());
        $days = array_values(array_unique(array_filter($days, static fn (int $day): bool => $day >= $first && $day <= $last)));
        sort($days);

        return $days === [] ? [$default] : $days;
    }

    private function getStart(RecurringOptions $options): CarbonImmutable
    {
        return $this->day($options->getRecurringInvoice()->getDateStart() ?? $this->clock->now());
    }

    /**
     * The calendar day, whatever the time and the timezone it came with.
     */
    private function day(DateTimeInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->format('Y-m-d'));
    }

    private function format(?DateTimeInterface $date, string $pattern): string
    {
        return $date instanceof DateTimeInterface ? (string) IntlDateFormatter::formatObject($date, $pattern, $this->translator->getLocale()) : '';
    }

    private function ordinal(int $day): string
    {
        $locale = $this->translator->getLocale();

        // In French only the first of the month is an ordinal: "le 1er", "le 15".
        if ($day > 1 && str_starts_with($locale, 'fr')) {
            return (string) $day;
        }

        return (string) new NumberFormatter($locale, NumberFormatter::ORDINAL)->format($day);
    }

    /**
     * @param list<string> $items
     */
    private function enumerate(array $items): string
    {
        $last = (string) array_pop($items);

        return $items === [] ? $last : implode(', ', $items) . ' ' . $this->translator->trans('invoice.recurring.every.and') . ' ' . $last;
    }
}
