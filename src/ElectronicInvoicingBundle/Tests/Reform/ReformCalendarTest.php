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

namespace Augias\ElectronicInvoicingBundle\Tests\Reform;

use Augias\ElectronicInvoicingBundle\Enum\ReformMilestone;
use Augias\ElectronicInvoicingBundle\Reform\ReformCalendar;
use Augias\ElectronicInvoicingBundle\Repository\ReformDateRepository;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ReformCalendar::class)]
final class ReformCalendarTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testTheLawsDatesUntilOneIsMoved(): void
    {
        $calendar = $this->calendar('2027-09-01 00:00');

        self::assertSame('2027-09-01', $calendar->date(ReformMilestone::ReportSmall)->format('Y-m-d'));
        self::assertTrue($calendar->isReached(ReformMilestone::ReportSmall), 'Required on the day itself.');

        $calendar->move(ReformMilestone::ReportSmall, new DateTimeImmutable('2028-01-01'), 'operator@example.com');

        self::assertSame('2028-01-01', $calendar->date(ReformMilestone::ReportSmall)->format('Y-m-d'));
        self::assertFalse($calendar->isReached(ReformMilestone::ReportSmall));
        self::assertSame('operator@example.com', $calendar->change(ReformMilestone::ReportSmall)?->getChangedBy());
        self::assertSame('2027-09-01', $calendar->date(ReformMilestone::IssueSmall)->format('Y-m-d'), 'The others stay.');
    }

    public function testMovedAgainThenBackToTheLawsDateLeavesNoTrace(): void
    {
        $calendar = $this->calendar('2026-12-08');
        $calendar->move(ReformMilestone::IssueSmall, new DateTimeImmutable('2028-01-01'), 'a');
        $calendar->move(ReformMilestone::IssueSmall, new DateTimeImmutable('2028-06-01'), 'b');

        $rows = self::getContainer()->get(ReformDateRepository::class)->findAll();
        self::assertCount(1, $rows);
        self::assertSame('b', $rows[0]->getChangedBy());

        $calendar->move(ReformMilestone::IssueSmall, new DateTimeImmutable('2027-09-01'), 'b');

        self::assertCount(0, self::getContainer()->get(ReformDateRepository::class)->findAll());
        self::assertSame('2027-09-01', $calendar->date(ReformMilestone::IssueSmall)->format('Y-m-d'));
    }

    private function calendar(string $now): ReformCalendar
    {
        return new ReformCalendar(
            self::getContainer()->get(ReformDateRepository::class),
            self::getContainer()->get('doctrine.orm.entity_manager'),
            new MockClock($now),
        );
    }
}
