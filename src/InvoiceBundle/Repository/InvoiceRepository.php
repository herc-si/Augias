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

namespace Augias\InvoiceBundle\Repository;

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Doctrine\NotArchived;
use Augias\CoreBundle\Exception\DocumentMustBeKept;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdpProvider;
use Augias\InvoiceBundle\Entity\CreditNoteAllocation;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\InvoiceReminder;
use Augias\InvoiceBundle\Entity\ReminderType;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Listener\Doctrine\IssuedDocumentRetentionListener;
use Augias\PaymentBundle\Entity\Payment;
use Augias\SettingsBundle\Entity\Setting;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use Brick\Math\Exception\MathException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeInterface;
use Deprecated;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Generator;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function implode;
use function intval;
use function sprintf;

/**
 * @extends EntityRepository<Invoice>
 * @see \Augias\InvoiceBundle\Tests\Repository\InvoiceRepositoryTest
 */
class InvoiceRepository extends EntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock
    ) {
        parent::__construct($registry, Invoice::class);
    }

    /**
     * What makes an invoice a sale, for the figures: issued and not cancelled.
     *
     * An archived one still is — archiving tidies a list, it takes nothing
     * back — but its status no longer says whether it was a draft, cancelled
     * or paid: having been paid, or closed by a credit note, does.
     */
    public static function isASale(string $alias): string
    {
        return sprintf(
            "(%1\$s.status NOT IN ('%2\$s', '%3\$s', '%4\$s', '%5\$s') OR (%1\$s.status = '%5\$s' AND (%1\$s.paidDate IS NOT NULL OR EXISTS (SELECT sale_allocation.id FROM %6\$s sale_allocation WHERE sale_allocation.invoice = %1\$s))))",
            $alias,
            InvoiceStatus::New->value,
            InvoiceStatus::Draft->value,
            InvoiceStatus::Cancelled->value,
            InvoiceStatus::Archived->value,
            CreditNoteAllocation::class,
        );
    }

    /**
     * Get the total amount for paid invoices.
     *
     * @throws MathException
     */
    #[Deprecated(message: 'This function is deprecated, and the one in PaymentRepository should be used instead')]
    public function getTotalIncome(?Client $client = null): BigNumber
    {
        @trigger_error(
            'This function is deprecated, and the one in PaymentRepository should be used instead',
            E_USER_DEPRECATED
        );

        return $this->getTotalByStatus(InvoiceStatus::Paid, $client);
    }

    /**
     * Get the total amount for a specific invoice status.
     *
     * @throws MathException
     */
    public function getTotalByStatus(InvoiceStatus $status, ?Client $client = null): BigNumber
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb->select('SUM(i.total)')
            ->andWhere('i.status = :status')
            ->setParameter('status', $status);

        if ($client instanceof Client) {
            $qb->andWhere('i.client = :client')
                ->setParameter('client', $client->getId(), UlidType::NAME);
        }

        try {
            return BigNumber::of($qb->getQuery()->getSingleResult());
        } catch (NoResultException | NonUniqueResultException) {
            return BigInteger::zero();
        }
    }

    /**
     * Get the total amount for outstanding invoices.
     */
    public function getTotalOutstanding(?Client $client = null): int
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb->select('SUM(i.balance)')
            ->andWhere('i.status = :status')
            ->setParameter('status', InvoiceStatus::Pending);

        if ($client instanceof Client) {
            $qb->andWhere('i.client = :client')
                ->setParameter('client', $client->getId(), UlidType::NAME);
        }

        $query = $qb->getQuery();

        try {
            return (int) $query->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    public function getTotalInvoices(): int
    {
        try {
            return (int) $this->createQueryBuilder('i')
                ->select('COUNT(i)')
                ->getQuery()
                ->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    /**
     * Counts non-recurring invoices created in the calendar month containing
     * `$date`. Used by the `invoices_per_month` quota gate. Scoping to the
     * active company is handled by the global `CompanyFilter`.
     */
    public function countCreatedInMonth(DateTimeInterface $date): int
    {
        $monthStart = (new DateTimeImmutable($date->format('Y-m-01 00:00:00'), $date->getTimezone()));
        $monthEnd = $monthStart->modify('+1 month');

        try {
            return (int) $this->createQueryBuilder('i')
                ->select('COUNT(i)')
                ->where('i.created >= :start')
                ->andWhere('i.created < :end')
                ->setParameter('start', $monthStart)
                ->setParameter('end', $monthEnd)
                ->getQuery()
                ->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    /**
     * Get the total number of invoices for a specific status.
     *
     * @param InvoiceStatus|InvoiceStatus[] $status
     */
    public function getCountByStatus(InvoiceStatus | array $status, ?Client $client = null): int
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb->select('COUNT(i)');

        if (is_array($status)) {
            $qb->andWhere($qb->expr()->in('i.status', ':status'));
        } else {
            $qb->andWhere('i.status = :status');
        }

        $qb->setParameter('status', $status);

        if ($client instanceof Client) {
            $qb->andWhere('i.client = :client')
                ->setParameter('client', $client->getId(), UlidType::NAME);
        }

        $query = $qb->getQuery();

        try {
            return (int) $query->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    /**
     * Gets the most recent created invoices.
     *
     * @return Invoice[]
     */
    public function getRecentInvoices(int $limit = 5): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb
            ->innerJoin('i.client', 'c')
            ->orderBy('i.created', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param list<string> $ids
     */
    public function deleteInvoices(array $ids): void
    {

        $em = $this->getEntityManager();

        $invoices = array_values(array_filter(array_map($this->find(...), $ids), static fn (mixed $entity): bool => $entity instanceof Invoice));

        // All or nothing, and said before anything goes: a selection that
        // mixes drafts with issued invoices deletes none of them, and
        // names the ones that have to stay.
        $issued = array_map(
            static fn (Invoice $invoice): string => $invoice->getInvoiceId(),
            array_filter($invoices, IssuedDocumentRetentionListener::wasIssued(...)),
        );

        if ($issued !== []) {
            throw new DocumentMustBeKept(sprintf('Invoices %s have been issued and must be kept.', implode(', ', $issued)), 'invoice.delete.issued', ['%number%' => implode(', ', $issued)]);
        }

        foreach ($invoices as $invoice) {
            $em->remove($invoice);
        }

        $em->flush();
    }

    /**
     * Checks if an invoice is paid in full.
     */
    public function isFullyPaid(Invoice $invoice): bool
    {
        $invoiceTotal = $invoice->getTotal();

        $totalPaid = $this->getEntityManager()
            ->getRepository(Payment::class)
            ->getTotalPaidForInvoice($invoice)
            ->toBigDecimal()
            // What credit notes took off it is no longer owed either.
            ->plus($this->getEntityManager()->getRepository(CreditNoteAllocation::class)->offsetTotalForInvoice($invoice));

        return $totalPaid->isEqualTo($invoiceTotal) || $totalPaid->isGreaterThan($invoiceTotal);
    }

    public function getTotalOutstandingForClient(Client $client): BigInteger
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb->select('SUM(i.balance) as total')
            ->andWhere('i.status = :status')
            ->andWhere('i.client = :client')
            ->setParameter('client', $client->getId(), UlidType::NAME)
            ->setParameter('status', InvoiceStatus::Pending);

        $query = $qb->getQuery();

        try {
            return BigInteger::of((string) $query->getSingleScalarResult());
        } catch (MathException | NoResultException | NonUniqueResultException) {
            return BigInteger::zero();
        }
    }

    /**
     * @param list<int> $ids
     */
    public function archiveInvoices(array $ids): void
    {
        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $invoice = $this->find($id);

            if (! $invoice instanceof Invoice) {
                continue;
            }

            $invoice->setArchived(true);

            $em->persist($invoice);
        }

        $em->flush();
    }

    /**
     * @param list<int> $ids
     */
    public function restoreInvoices(array $ids): void
    {
        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $invoice = $this->find($id);

            if (! $invoice instanceof Invoice) {
                continue;
            }

            $invoice->setArchived(null);

            $em->persist($invoice);
        }

        $em->flush();
    }

    /**
     * Get overdue invoices with client information for dashboard.
     *
     * @return Invoice[]
     */
    public function getOverdueInvoices(int $limit = 5): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb
            ->innerJoin('i.client', 'c')
            ->addSelect('c')
            ->andWhere('i.status = :status')
            ->setParameter('status', InvoiceStatus::Overdue)
            ->orderBy('i.due', 'ASC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get draft invoices with client information for dashboard.
     *
     * @return Invoice[]
     */
    public function getDraftInvoices(int $limit = 5): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb
            ->innerJoin('i.client', 'c')
            ->addSelect('c')
            ->andWhere('i.status = :status')
            ->setParameter('status', InvoiceStatus::Draft)
            ->orderBy('i.created', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get total outstanding amount grouped by currency for dashboard stats.
     *
     * @return array<string, BigInteger>
     * @throws MathException
     */
    public function getTotalOutstandingByCurrency(): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb->select('SUM(i.balance) as total', 'c.currencyCode')
            ->innerJoin('i.client', 'c')
            ->andWhere('i.status = :pendingStatus OR i.status = :overdueStatus')
            ->setParameter('pendingStatus', InvoiceStatus::Pending)
            ->setParameter('overdueStatus', InvoiceStatus::Overdue)
            ->groupBy('c.currencyCode');

        $results = [];
        foreach ($qb->getQuery()->getArrayResult() as $result) {
            if (null !== $result['currencyCode'] && '' !== $result['currencyCode'] && null !== $result['total']) {
                $results[$result['currencyCode']] = BigInteger::of($result['total']);
            }
        }

        return $results;
    }

    /**
     * Get overdue invoice totals grouped by currency for dashboard stats.
     *
     * @return array<string, BigInteger>
     * @throws MathException
     */
    public function getOverdueAmountByCurrency(): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb->select('SUM(i.balance) as total', 'c.currencyCode')
            ->innerJoin('i.client', 'c')
            ->andWhere('i.status = :status')
            ->setParameter('status', InvoiceStatus::Overdue)
            ->groupBy('c.currencyCode');

        $results = [];
        foreach ($qb->getQuery()->getArrayResult() as $result) {
            if (null !== $result['currencyCode'] && '' !== $result['currencyCode'] && null !== $result['total']) {
                $results[$result['currencyCode']] = BigInteger::of($result['total']);
            }
        }

        return $results;
    }

    /**
     * Get invoice count by status for distribution chart.
     *
     * @return array<string, int>
     */
    public function getCountByStatusAll(): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb->select('i.status', 'COUNT(i.id) as count')
            ->groupBy('i.status');

        $results = [];
        foreach ($qb->getQuery()->getArrayResult() as $result) {
            $status = $result['status'];
            $results[$status instanceof InvoiceStatus ? $status->value : $status] = (int) $result['count'];
        }

        return $results;
    }

    /**
     * Get recently sent invoices (pending status) for activity feed.
     *
     * @return Invoice[]
     */
    public function getRecentlySentInvoices(int $limit = 5): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb
            ->innerJoin('i.client', 'c')
            ->addSelect('c')
            ->andWhere('i.status = :status')
            ->setParameter('status', InvoiceStatus::Pending)
            ->orderBy('i.updated', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get recently generated recurring invoices for activity feed.
     *
     * @return Invoice[]
     */
    public function getRecentRecurringGeneratedInvoices(int $limit = 5): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb
            ->innerJoin('i.client', 'c')
            ->addSelect('c')
            ->innerJoin('i.recurringInvoice', 'ri')
            ->addSelect('ri')
            ->orderBy('i.created', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get pending invoices that are past their due date.
     * Uses toIterable() for memory-efficient streaming.
     *
     * Passed, not reached: an invoice falls overdue the day after its due
     * date, the same day the first overdue reminder goes out. `due` is a DATE
     * column, so today is bound as a date — bound as a datetime, the current
     * time of day made an invoice due today overdue by mid-morning, on every
     * database.
     *
     * @return iterable<Invoice>
     */
    public function getPendingOverdueInvoices(): iterable
    {
        $qb = NotArchived::in($this->createQueryBuilder('i'), 'i');

        $qb->andWhere('i.status = :status')
            ->andWhere('i.due < :today')
            ->andWhere('i.due IS NOT NULL')
            ->setParameter('status', InvoiceStatus::Pending)
            ->setParameter('today', $this->clock->now(), Types::DATE_IMMUTABLE);

        return $qb->getQuery()->toIterable();
    }

    /**
     * Get pending invoices needing pre-due reminders, across every company at once.
     *
     * Companies opt in through their settings, so those are joined here rather than resolved by the
     * caller: one query covers the whole tenant base instead of one query per tenant. The caller is
     * responsible for suspending the company filter, otherwise this is scoped to a single company.
     *
     * Only the fields needed to dispatch a reminder are selected — hydrating entities for a scan
     * this wide would hold every matched invoice in the identity map.
     *
     * @return iterable<array{invoiceId: Ulid, companyId: Ulid, due: DateTimeImmutable|null}>
     * @throws DateMalformedStringException
     */
    public function getInvoicesNeedingPreDueReminders(int $daysBeforeDue): iterable
    {
        $targetDate = $this->clock->now()->modify(sprintf('+%d days', $daysBeforeDue));

        $qb = $this->createReminderCandidateQueryBuilder(ReminderType::PreDue, $targetDate);

        $qb
            ->innerJoin(Setting::class, 's_pre_due', 'WITH', 's_pre_due.company = c AND s_pre_due.key = :preDueKey AND s_pre_due.value = :enabled')
            ->innerJoin(Setting::class, 's_days', 'WITH', 's_days.company = c AND s_days.key = :daysKey AND s_days.value = :days')
            ->andWhere('i.status = :status')
            ->setParameter('status', InvoiceStatus::Pending)
            ->setParameter('preDueKey', 'invoice/reminder/pre_due_enabled')
            ->setParameter('daysKey', 'invoice/reminder/pre_due_days')
            ->setParameter('days', (string) $daysBeforeDue);

        return $this->hydrateReminderCandidates($qb->getQuery()->toIterable([], AbstractQuery::HYDRATE_SCALAR));
    }

    /**
     * Get overdue invoices needing reminders, across every company at once.
     *
     * @return iterable<array{invoiceId: Ulid, companyId: Ulid, due: DateTimeImmutable|null}>
     * @throws DateMalformedStringException
     * @see self::getInvoicesNeedingPreDueReminders() for why this scans all companies at once.
     */
    public function getInvoicesNeedingOverdueReminders(int $daysOverdue, ReminderType $reminderType): iterable
    {
        $targetDate = $this->clock->now()->modify(sprintf('-%d days', $daysOverdue));

        $qb = $this->createReminderCandidateQueryBuilder($reminderType, $targetDate);

        $qb
            ->andWhere('i.status IN (:statuses)')
            ->setParameter('statuses', [InvoiceStatus::Pending, InvoiceStatus::Overdue]);

        return $this->hydrateReminderCandidates($qb->getQuery()->toIterable([], AbstractQuery::HYDRATE_SCALAR));
    }

    /**
     * Scalar hydration hands back raw driver values — a 16 byte binary string for a ULID on MySQL,
     * a uuid string on Postgres, and a plain date string for the due date. Run them back through
     * the mapped Doctrine types so callers get the same objects entity hydration would have given
     * them, without the identity map cost of hydrating whole invoices.
     *
     * @param iterable<array{invoiceId: mixed, companyId: mixed, due: mixed}> $rows
     * @return Generator<int, array{invoiceId: Ulid, companyId: Ulid, due: DateTimeImmutable|null}>
     */
    private function hydrateReminderCandidates(iterable $rows): Generator
    {
        $platform = $this->getEntityManager()->getConnection()->getDatabasePlatform();
        $ulidType = Type::getType(UlidType::NAME);
        $dateType = Type::getType(Types::DATE_IMMUTABLE);

        foreach ($rows as $row) {
            yield [
                'invoiceId' => $ulidType->convertToPHPValue($row['invoiceId'], $platform),
                'companyId' => $ulidType->convertToPHPValue($row['companyId'], $platform),
                'due' => $dateType->convertToPHPValue($row['due'], $platform),
            ];
        }
    }

    /**
     * Invoices due on an exact date that have not had this reminder type recorded yet, limited to
     * companies with reminders switched on.
     *
     * The anti-join needs no company predicate of its own — an invoice id already identifies a
     * single tenant's row.
     */
    private function createReminderCandidateQueryBuilder(ReminderType $reminderType, DateTimeInterface $targetDate): QueryBuilder
    {
        return NotArchived::in($this->createQueryBuilder('i'), 'i')
            ->select('i.id AS invoiceId', 'c.id AS companyId', 'i.due AS due')
            ->innerJoin('i.company', 'c')
            ->innerJoin(Setting::class, 's_enabled', 'WITH', 's_enabled.company = c AND s_enabled.key = :enabledKey AND s_enabled.value = :enabled')
            ->leftJoin(InvoiceReminder::class, 'r', 'WITH', 'r.invoice = i.id AND r.reminderType = :reminderType')
            // Refused by the client on the electronic invoicing platform: not
            // chased for money it said it does not owe (test instance,
            // 01/12/2026). A credit note is what closes it.
            ->leftJoin(ElectronicInvoiceSubmission::class, 'refused', 'WITH', 'refused.invoice = i.id AND refused.statusCode = :refusedByClient')
            ->andWhere('i.due = :targetDate')
            ->andWhere('r.id IS NULL')
            ->andWhere('refused.id IS NULL')
            ->setParameter('refusedByClient', SuperPdpProvider::REFUSED_STATUS_CODE)
            ->setParameter('targetDate', $targetDate, Types::DATE_IMMUTABLE)
            ->setParameter('reminderType', $reminderType)
            ->setParameter('enabledKey', 'invoice/reminder/enabled')
            ->setParameter('enabled', '1');
    }

    /**
     * The distinct pre-due windows configured across all companies.
     *
     * Pre-due reminders fire a company-configured number of days before the due date, so the scan
     * runs once per distinct window rather than once per company.
     *
     * @return list<int>
     */
    public function getConfiguredPreDueDays(): array
    {
        $values = $this->getEntityManager()
            ->createQueryBuilder()
            ->select('DISTINCT s.value')
            ->from(Setting::class, 's')
            ->where('s.key = :daysKey')
            ->andWhere('s.value IS NOT NULL')
            ->setParameter('daysKey', 'invoice/reminder/pre_due_days')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_unique(array_map(intval(...), $values)));
    }
}
