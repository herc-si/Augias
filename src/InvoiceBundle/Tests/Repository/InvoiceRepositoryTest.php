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

namespace Augias\InvoiceBundle\Tests\Repository;

use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdpProvider;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\ReminderType;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\InvoiceBundle\Test\Factory\InvoiceReminderFactory;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;
use function array_map;
use function iterator_to_array;

#[CoversClass(InvoiceRepository::class)]
final class InvoiceRepositoryTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private InvoiceRepository $repository;

    private ClockInterface $clock;

    protected function setUp(): void
    {
        parent::setUp();

        $registry = self::getContainer()->get('doctrine');

        // Create a frozen clock for consistent test execution with UTC timezone
        $this->clock = new MockClock(new DateTimeImmutable('2024-02-01 10:00:00', new DateTimeZone('UTC')));

        // Create repository with the frozen clock
        $this->repository = new InvoiceRepository($registry, $this->clock);
    }

    public function testGetInvoicesNeedingPreDueRemindersReturnsInvoicesDueInSpecifiedDays(): void
    {
        $dueDate = $this->clock->now()->modify('+3 days')->setTime(0, 0)->modify('+6 hours');

        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $dueDate,
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingPreDueReminders(3));

        self::assertCount(1, $results);
        self::assertSame($invoice->getId()->toBase32(), $results[0]['invoiceId']->toBase32());
    }

    /**
     * The scan hydrates scalars for speed, which hands back raw driver values — a binary string for
     * a ULID, a plain string for the date. They have to come back out as the mapped types, or the
     * dispatched message carries a binary id and never works out the days until due.
     */
    public function testGetInvoicesNeedingPreDueRemindersReturnsMappedTypesNotRawDriverValues(): void
    {
        InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $this->clock->now()->modify('+3 days'),
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingPreDueReminders(3));

        self::assertCount(1, $results);
        self::assertInstanceOf(Ulid::class, $results[0]['invoiceId']);
        self::assertInstanceOf(Ulid::class, $results[0]['companyId']);
        self::assertInstanceOf(DateTimeImmutable::class, $results[0]['due']);
        self::assertSame($this->company->getId()->toBase32(), $results[0]['companyId']->toBase32());
        self::assertSame('2024-02-04', $results[0]['due']->format('Y-m-d'));
    }

    public function testGetInvoicesNeedingPreDueRemindersExcludesInvoicesAlreadySentReminder(): void
    {
        $dueDate = $this->clock->now()->modify('+3 days');

        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $dueDate,
        ]);

        // Create a pre-due reminder for this invoice
        InvoiceReminderFactory::createOne([
            'invoice' => $invoice,
            'company' => $this->company,
            'reminderType' => ReminderType::PreDue,
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingPreDueReminders(3));

        self::assertCount(0, $results);
    }

    public function testGetInvoicesNeedingPreDueRemindersExcludesInvoicesNotDueInRange(): void
    {

        // Invoice due in 5 days (outside the 3-day window)
        InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $this->clock->now()->modify('+5 days'),
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingPreDueReminders(3));

        self::assertCount(0, $results);
    }

    public function testGetInvoicesNeedingPreDueRemindersExcludesNonPendingInvoices(): void
    {
        $dueDate = $this->clock->now()->modify('+3 days');

        // Paid invoice
        InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Paid,
            'due' => $dueDate,
        ]);

        // Draft invoice
        InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Draft,
            'due' => $dueDate,
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingPreDueReminders(3));

        self::assertCount(0, $results);
    }

    public function testGetInvoicesNeedingOverdueRemindersReturnsOverdueInvoices(): void
    {
        $dueDate = $this->clock->now()->modify('-1 day')->setTime(0, 0)->modify('+6 hours');

        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $dueDate,
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingOverdueReminders(1, ReminderType::Overdue1));

        self::assertCount(1, $results);
        self::assertSame($invoice->getId()->toBase32(), $results[0]['invoiceId']->toBase32());
    }

    /**
     * Refused by the client on the electronic invoicing platform, an invoice
     * is not chased; disputed only, it still is (test instance, 01/12/2026).
     */
    public function testAnInvoiceTheClientRefusedIsNotChased(): void
    {
        $dueDate = $this->clock->now()->modify('-1 day');

        $refused = InvoiceFactory::createOne(['company' => $this->company, 'status' => InvoiceStatus::Pending, 'due' => $dueDate]);
        $disputed = InvoiceFactory::createOne(['company' => $this->company, 'status' => InvoiceStatus::Pending, 'due' => $dueDate]);

        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');

        foreach ([[$refused, SuperPdpProvider::REFUSED_STATUS_CODE], [$disputed, SuperPdpProvider::DISPUTED_STATUS_CODE]] as [$invoice, $statusCode]) {
            $submission = new ElectronicInvoiceSubmission();
            $submission->setInvoice($invoice)->setProvider('super_pdp')->setSuccess(true)->setStatusCode($statusCode);
            $entityManager->persist($submission);
        }

        $entityManager->flush();

        $results = iterator_to_array($this->repository->getInvoicesNeedingOverdueReminders(1, ReminderType::Overdue1));

        self::assertSame([$disputed->getId()->toBase32()], array_map(static fn (array $row): string => $row['invoiceId']->toBase32(), $results));
    }

    public function testGetInvoicesNeedingOverdueRemindersExcludesInvoicesAlreadySentReminder(): void
    {
        $dueDate = $this->clock->now()->modify('-1 day');

        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $dueDate,
        ]);

        // Create a 1-day overdue reminder
        InvoiceReminderFactory::createOne([
            'invoice' => $invoice,
            'company' => $this->company,
            'reminderType' => ReminderType::Overdue1,
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingOverdueReminders(1, ReminderType::Overdue1));

        self::assertCount(0, $results);
    }

    public function testGetInvoicesNeedingOverdueRemindersReturnsInvoicesForSpecificOverdueDays(): void
    {

        // 1 day overdue
        InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $this->clock->now()->modify('-1 day')->setTime(0, 0)->modify('+6 hours'),
        ]);

        // 7 days overdue
        $invoice7Days = InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $this->clock->now()->modify('-7 days')->setTime(0, 0)->modify('+6 hours'),
        ]);

        // 14 days overdue
        InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => $this->clock->now()->modify('-14 days')->setTime(0, 0)->modify('+6 hours'),
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingOverdueReminders(7, ReminderType::Overdue7));

        self::assertCount(1, $results);
        self::assertSame($invoice7Days->getId()->toBase32(), $results[0]['invoiceId']->toBase32());
    }

    public function testGetInvoicesNeedingOverdueRemindersExcludesPaidInvoices(): void
    {
        $dueDate = $this->clock->now()->modify('-1 day');

        // Paid invoice - should be excluded
        InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Paid,
            'due' => $dueDate,
        ]);

        // Overdue invoice - should be included now
        $overdueInvoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Overdue,
            'due' => $dueDate,
        ]);

        $results = iterator_to_array($this->repository->getInvoicesNeedingOverdueReminders(1, ReminderType::Overdue1));

        self::assertCount(1, $results);
        self::assertSame($overdueInvoice->getId()->toBase32(), $results[0]['invoiceId']->toBase32());
    }

    /**
     * The clock reads 10:00 on 1 February: an invoice due that day is not late
     * yet, one due the day before is.
     */
    public function testAnInvoiceDueTodayIsNotOverdueUntilTomorrow(): void
    {
        $dueToday = InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => new DateTimeImmutable('2024-02-01'),
        ]);

        $dueYesterday = InvoiceFactory::createOne([
            'company' => $this->company,
            'status' => InvoiceStatus::Pending,
            'due' => new DateTimeImmutable('2024-01-31'),
        ]);

        $overdueIds = array_map(
            static fn (Invoice $invoice): string => $invoice->getId()->toBase32(),
            iterator_to_array($this->repository->getPendingOverdueInvoices(), false),
        );

        self::assertSame([$dueYesterday->getId()->toBase32()], $overdueIds);
        self::assertNotContains($dueToday->getId()->toBase32(), $overdueIds);
    }

    public function testCountCreatedInMonthCountsInvoicesInTheCalendarMonth(): void
    {
        $month = new DateTimeImmutable('2024-02-15 10:00:00', new DateTimeZone('UTC'));

        InvoiceFactory::createMany(3, [
            'company' => $this->company,
            'created' => new DateTimeImmutable('2024-02-10 10:00:00', new DateTimeZone('UTC')),
        ]);

        InvoiceFactory::createOne([
            'company' => $this->company,
            'created' => new DateTimeImmutable('2024-02-28 23:00:00', new DateTimeZone('UTC')),
        ]);

        // Outside the month (should be excluded)
        InvoiceFactory::createOne([
            'company' => $this->company,
            'created' => new DateTimeImmutable('2024-01-31 23:00:00', new DateTimeZone('UTC')),
        ]);
        InvoiceFactory::createOne([
            'company' => $this->company,
            'created' => new DateTimeImmutable('2024-03-01 00:00:00', new DateTimeZone('UTC')),
        ]);

        self::assertSame(4, $this->repository->countCreatedInMonth($month));
    }

    public function testCountCreatedInMonthReturnsZeroWhenNoInvoicesExist(): void
    {
        $month = new DateTimeImmutable('2024-04-15 10:00:00', new DateTimeZone('UTC'));

        self::assertSame(0, $this->repository->countCreatedInMonth($month));
    }
}
