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
use Augias\CronBundle\Enum\ScheduleRecurringType;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\InvoiceBundle\Enum\RecurringInvoiceStatus;
use Augias\InvoiceBundle\Recurring\RecurringSchedule;
use Brick\Math\BigInteger;
use Brick\Math\Exception\MathException;
use Carbon\CarbonInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;

/**
 * @extends EntityRepository<RecurringInvoice>
 */
class RecurringInvoiceRepository extends EntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly RecurringSchedule $recurringSchedule,
        private readonly ClockInterface $clock
    ) {
        parent::__construct($registry, RecurringInvoice::class);
    }

    /**
     * @param list<int> $ids
     */
    public function deleteInvoices(array $ids): void
    {

        $em = $this->getEntityManager();

        /** @var RecurringInvoice[] $invoices */
        $invoices = $this->findBy(['id' => $ids]);

        foreach ($invoices as $invoice) {
            $em->remove($invoice);
        }

        $em->flush();
    }

    /**
     * Restore archived recurring invoices.
     *
     * @param list<int> $ids
     */
    public function restoreInvoices(array $ids): void
    {
        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $invoice = $this->find($id);

            if (! $invoice instanceof RecurringInvoice) {
                continue;
            }

            $invoice->setArchived(null);

            $em->persist($invoice);
        }

        $em->flush();
    }

    /**
     * Not those of an archived client: it is one that is no longer worked
     * with, and nothing new is invoiced to it.
     *
     * @return iterable<RecurringInvoice>
     */
    public function getActiveRecurringInvoices(): iterable
    {
        return NotArchived::in(NotArchived::in($this->createQueryBuilder('ri')->innerJoin('ri.client', 'c'), 'ri'), 'c')
            ->andWhere('ri.status = :status')
            ->innerJoin('ri.recurringOptions', 'ro')
            ->setParameter('status', RecurringInvoiceStatus::Active->value)
            ->getQuery()
            ->toIterable();
    }

    /**
     * Get upcoming recurring invoices that will be generated within the next N days.
     *
     * Both bounds are inclusive whole days: a series ending today still shows.
     * `date_start` and `date_end` are DATE columns, so the bounds are bound as
     * dates — as datetimes, the time of day dropped a series ending today.
     *
     * @return RecurringInvoice[]
     */
    public function getUpcomingRecurringInvoices(int $days = 7, int $limit = 3): array
    {
        $today = $this->clock->now();
        $futureDate = $today->modify(sprintf('+%d days', $days));

        $qb = NotArchived::in(NotArchived::in($this->createQueryBuilder('ri'), 'ri'), 'c');

        $qb
            ->innerJoin('ri.client', 'c')
            ->addSelect('c')
            ->innerJoin('ri.recurringOptions', 'ro')
            ->addSelect('ro')
            ->andWhere('ri.status = :status')
            ->andWhere('ri.dateStart <= :futureDate')
            ->andWhere('(ri.dateEnd IS NULL OR ri.dateEnd >= :today)')
            ->setParameter('status', RecurringInvoiceStatus::Active->value)
            ->setParameter('today', $today, Types::DATE_IMMUTABLE)
            ->setParameter('futureDate', $futureDate, Types::DATE_IMMUTABLE)
            ->orderBy('ri.dateStart', 'ASC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get the total number of recurring invoices for a specific status.
     */
    public function getCountByStatus(RecurringInvoiceStatus $status): int
    {
        $qb = NotArchived::in($this->createQueryBuilder('ri'), 'ri');

        $qb->select('COUNT(ri)')
            ->andWhere('ri.status = :status')
            ->setParameter('status', $status->value);

        $query = $qb->getQuery();

        try {
            return (int) $query->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    /**
     * Count recurring invoices that will generate in the next N days.
     */
    public function getUpcomingCount(int $days = 7): int
    {
        $now = $this->clock->now();
        $count = 0;

        /** @var RecurringInvoice[] $activeInvoices */
        $activeInvoices = NotArchived::in($this->createQueryBuilder('ri'), 'ri')
            ->andWhere('ri.status = :status')
            ->innerJoin('ri.recurringOptions', 'ro')
            ->addSelect('ro')
            ->setParameter('status', RecurringInvoiceStatus::Active->value)
            ->getQuery()
            ->getResult();

        foreach ($activeInvoices as $invoice) {
            $nextRunDate = $this->recurringSchedule->getNextRunDate($invoice->getRecurringOptions());

            if ($nextRunDate instanceof CarbonInterface && $nextRunDate->isAfter($now) && $nextRunDate->diffInDays($now) <= $days) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Get the total number of invoices generated from recurring invoices.
     */
    public function getTotalGeneratedInvoices(): int
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        $qb->select('COUNT(i)')
            ->from(Invoice::class, 'i')
            ->where('i.recurringInvoice IS NOT NULL');

        $query = $qb->getQuery();

        try {
            return (int) $query->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    /**
     * Calculate Monthly Recurring Revenue (MRR) grouped by currency.
     * Normalizes non-monthly recurring invoices:
     * - DAILY × 30
     * - WEEKLY × 4.33 (52/12)
     * - MONTHLY × 1
     * - YEARLY ÷ 12
     *
     * @return array<string, BigInteger>
     * @throws MathException
     */
    public function getMonthlyRecurringRevenueByCurrency(): array
    {
        /** @var RecurringInvoice[] $activeInvoices */
        $activeInvoices = NotArchived::in($this->createQueryBuilder('ri'), 'ri')
            ->innerJoin('ri.recurringOptions', 'ro')
            ->addSelect('ro')
            ->innerJoin('ri.client', 'c')
            ->addSelect('c')
            ->andWhere('ri.status = :status')
            ->setParameter('status', RecurringInvoiceStatus::Active->value)
            ->getQuery()
            ->getResult();

        $results = [];

        foreach ($activeInvoices as $invoice) {
            $currencyCode = $invoice->getClient()->getCurrencyCode();
            $total = BigInteger::of((string) $invoice->getTotal());

            if (null === $currencyCode) {
                continue;
            }

            $recurringType = $invoice->getRecurringOptions()->getType();

            if (null === $recurringType) {
                continue;
            }

            // Normalize to monthly revenue
            $monthlyAmount = match ($recurringType) {
                ScheduleRecurringType::DAILY => $total->multipliedBy(30),
                ScheduleRecurringType::WEEKLY => $total->multipliedBy(433)->dividedBy(100), // × 4.33
                ScheduleRecurringType::MONTHLY => $total,
                ScheduleRecurringType::YEARLY => $total->dividedBy(12),
            };

            if (! isset($results[$currencyCode])) {
                $results[$currencyCode] = BigInteger::zero();
            }

            $results[$currencyCode] = $results[$currencyCode]->plus($monthlyAmount);
        }

        return $results;
    }
}
