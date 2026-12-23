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

namespace Augias\InvoiceBundle\Tests\Recurring;

use Augias\CronBundle\Enum\ScheduleEndType;
use Augias\CronBundle\Enum\ScheduleRecurringType;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\InvoiceBundle\Entity\RecurringOptions;
use Augias\InvoiceBundle\Recurring\RecurringSchedule;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\IdentityTranslator;
use function iterator_to_array;

final class RecurringScheduleTest extends TestCase
{
    #[DataProvider('getEndDateDataProvider')]
    public function testGetEndDate(RecurringOptions $options, ?string $expected): void
    {
        $scheduleFormatter = new RecurringSchedule(new IdentityTranslator(), new MockClock('2024-01-01'));

        self::assertEquals($expected, $scheduleFormatter->getEndDate($options)?->format('Y-m-d'));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('getOccurrencesProvider')]
    public function testGetOccurrences(RecurringOptions $options, array $expected): void
    {
        $scheduleFormatter = new RecurringSchedule(new IdentityTranslator(), new MockClock('2024-01-01'));

        $occurrences = array_map(static fn (DateTimeInterface $date) => $date->format('Y-m-d'), iterator_to_array($scheduleFormatter->getOccurrences($options)));

        self::assertSame($expected, $occurrences);
    }

    /**
     * What the hourly command does: is today a day of the schedule?
     *
     * @param list<int> $days
     * @param list<string> $expected
     */
    #[DataProvider('provideIssuedDays')]
    public function testTheDaysAnInvoiceIsIssuedOn(ScheduleRecurringType $type, array $days, string $start, ?int $occurrences, string $until, array $expected): void
    {
        $options = $this->options($type, $days, $start, $occurrences);
        $issued = [];

        for ($day = CarbonImmutable::parse('2027-01-01 09:00'); $day->format('Y-m-d') <= $until; $day = $day->addDay()) {
            $schedule = new RecurringSchedule(new IdentityTranslator(), new MockClock($day->toDateTimeImmutable()));

            if ($schedule->getNextRunDate($options)?->isSameDay($day) === true) {
                $issued[] = $day->format('Y-m-d');
            }
        }

        self::assertSame($expected, $issued);
    }

    /**
     * @return iterable<string, array{ScheduleRecurringType, list<int>, string, ?int, string, list<string>}>
     */
    public static function provideIssuedDays(): iterable
    {
        yield 'once in the month of a yearly schedule, on the day it started' => [ScheduleRecurringType::YEARLY, [1], '2027-01-15', null, '2027-03-01', ['2027-01-15']];
        yield 'the last day of a month too short for a yearly schedule' => [ScheduleRecurringType::YEARLY, [2], '2026-12-31', null, '2027-03-05', ['2027-02-28']];
        yield 'nothing before the start date' => [ScheduleRecurringType::DAILY, [], '2027-01-04', null, '2027-01-05', ['2027-01-04', '2027-01-05']];
        yield 'three daily invoices, not four' => [ScheduleRecurringType::DAILY, [], '2027-01-01', 3, '2027-01-10', ['2027-01-01', '2027-01-02', '2027-01-03']];
        yield 'three Mondays from a Wednesday' => [ScheduleRecurringType::WEEKLY, [1], '2027-01-06', 3, '2027-02-28', ['2027-01-11', '2027-01-18', '2027-01-25']];
        yield 'three times the 15th from the 23rd' => [ScheduleRecurringType::MONTHLY, [15], '2026-12-23', 3, '2027-05-31', ['2027-01-15', '2027-02-15', '2027-03-15']];
        yield 'the 31st only where there is one' => [ScheduleRecurringType::MONTHLY, [31], '2027-01-01', null, '2027-04-30', ['2027-01-31', '2027-03-31']];
        yield 'a day no calendar has is not looked for without end' => [ScheduleRecurringType::MONTHLY, [45], '2027-01-10', null, '2027-01-31', ['2027-01-10']];
    }

    public function testNothingIsIssuedAfterTheEndDate(): void
    {
        $options = $this->options(ScheduleRecurringType::DAILY, [], '2027-01-01', null);
        $options->setEndType(ScheduleEndType::ON)->setEndDate(CarbonImmutable::parse('2027-01-05'));

        self::assertSame('2027-01-05', new RecurringSchedule(new IdentityTranslator(), new MockClock('2027-01-05 09:00'))->getNextRunDate($options)?->format('Y-m-d'));
        self::assertNull(new RecurringSchedule(new IdentityTranslator(), new MockClock('2027-01-06 09:00'))->getNextRunDate($options));
    }

    /**
     * @param list<int> $days
     */
    private function options(ScheduleRecurringType $type, array $days, string $start, ?int $occurrences): RecurringOptions
    {
        $invoice = new RecurringInvoice();
        $invoice->setDateStart(CarbonImmutable::parse($start));

        $options = new RecurringOptions();
        $options->setRecurringInvoice($invoice);

        return $options->setType($type)
            ->setDays($days)
            ->setEndType($occurrences === null ? ScheduleEndType::NEVER : ScheduleEndType::AFTER)
            ->setEndOccurrence($occurrences);
    }

    /**
     * @return iterable<array{options: RecurringOptions, expected: string|null}>
     */
    public static function getEndDateDataProvider(): iterable
    {
        // DAILY
        yield 'daily schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => '2024-01-10',
        ];
        yield 'daily schedule ending on specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => '2024-01-15',
        ];
        yield 'never ending daily schedule' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::NEVER);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);

                return $recurringOptions;
            })(),
            'expected' => null,
        ];

        // WEEKLY
        yield 'weekly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => '2024-03-04',
        ];
        yield 'weekly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndOccurrence(5);

                return $recurringOptions;
            })(),
            'expected' => '2024-01-29',
        ];
        yield 'weekly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([1, 3, 5]);

                return $recurringOptions;
            })(),
            'expected' => '2024-01-22',
        ];
        yield 'weekly schedule running on specific days, ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => '2024-01-15',
        ];

        // MONTHLY
        yield 'monthly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => '2024-10-01',
        ];
        yield 'monthly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(5);

                return $recurringOptions;
            })(),
            'expected' => '2024-05-01',
        ];
        yield 'monthly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([5, 15, 25]);

                return $recurringOptions;
            })(),
            'expected' => '2024-04-05',
        ];
        yield 'monthly schedule running on specific days, ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => '2024-01-15',
        ];

        // YEARLY
        yield 'yearly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => '2033-01-01',
        ];
        yield 'yearly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(5);

                return $recurringOptions;
            })(),
            'expected' => '2028-01-01',
        ];
        yield 'yearly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([3, 6, 9]);

                return $recurringOptions;
            })(),
            'expected' => '2027-03-01',
        ];
        yield 'yearly schedule ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => '2024-01-15',
        ];
    }

    /**
     * @return iterable<array{options: RecurringOptions, expected: list<string>}>
     */
    public static function getOccurrencesProvider(): iterable
    {
        // DAILY
        yield 'daily schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-02',
                '2024-01-03',
                '2024-01-04',
                '2024-01-05',
                '2024-01-06',
                '2024-01-07',
                '2024-01-08',
                '2024-01-09',
                '2024-01-10',
            ],
        ];
        yield 'daily schedule ending on specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-02',
                '2024-01-03',
                '2024-01-04',
                '2024-01-05',
                '2024-01-06',
                '2024-01-07',
                '2024-01-08',
                '2024-01-09',
                '2024-01-10',
            ],
        ];
        yield 'never ending daily schedule' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::NEVER);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-02',
                '2024-01-03',
                '2024-01-04',
                '2024-01-05',
                '2024-01-06',
                '2024-01-07',
                '2024-01-08',
                '2024-01-09',
                '2024-01-10',
            ],
        ];

        // WEEKLY
        yield 'weekly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setDays([1]);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-08',
                '2024-01-15',
                '2024-01-22',
                '2024-01-29',
                '2024-02-05',
                '2024-02-12',
                '2024-02-19',
                '2024-02-26',
                '2024-03-04',
            ],
        ];
        yield 'weekly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setDays([4]);
                $recurringOptions->setEndOccurrence(5);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-04',
                '2024-01-11',
                '2024-01-18',
                '2024-01-25',
                '2024-02-01',
            ],
        ];
        yield 'weekly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([1, 3, 5]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-03',
                '2024-01-05',
                '2024-01-08',
                '2024-01-10',
                '2024-01-12',
                '2024-01-15',
                '2024-01-17',
                '2024-01-19',
                '2024-01-22',
            ],
        ];
        yield 'weekly schedule running on specific days, ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setDays([1, 3, 5]);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-03',
                '2024-01-05',
                '2024-01-08',
                '2024-01-10',
                '2024-01-12',
                '2024-01-15',
            ],
        ];

        // MONTHLY
        yield 'monthly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([1, 3, 5]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-03',
                '2024-01-05',
                '2024-02-01',
                '2024-02-03',
                '2024-02-05',
                '2024-03-01',
                '2024-03-03',
                '2024-03-05',
                '2024-04-01',
            ],
        ];
        yield 'monthly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(5);
                $recurringOptions->setDays([12, 22]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-12',
                '2024-01-22',
                '2024-02-12',
                '2024-02-22',
                '2024-03-12',
            ],
        ];
        yield 'monthly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([5, 15, 25]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-05',
                '2024-01-15',
                '2024-01-25',
                '2024-02-05',
                '2024-02-15',
                '2024-02-25',
                '2024-03-05',
                '2024-03-15',
                '2024-03-25',
                '2024-04-05',
            ],
        ];
        yield 'monthly schedule running on specific days, ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setDays([5, 15, 25]);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-05',
                '2024-01-15',
            ],
        ];

        // YEARLY
        yield 'yearly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([3, 10]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-03-01',
                '2024-10-01',
                '2025-03-01',
                '2025-10-01',
                '2026-03-01',
                '2026-10-01',
                '2027-03-01',
                '2027-10-01',
                '2028-03-01',
                '2028-10-01',
            ],
        ];
        yield 'yearly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(5);
                $recurringOptions->setDays([3, 10]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-03-01',
                '2024-10-01',
                '2025-03-01',
                '2025-10-01',
                '2026-03-01',
            ],
        ];
        yield 'yearly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([3, 6, 9]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-03-01',
                '2024-06-01',
                '2024-09-01',
                '2025-03-01',
                '2025-06-01',
                '2025-09-01',
                '2026-03-01',
                '2026-06-01',
                '2026-09-01',
                '2027-03-01',
            ],
        ];
        yield 'yearly schedule ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setDays([4]);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-05-15'));

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-04-01',
            ],
        ];
    }
}
