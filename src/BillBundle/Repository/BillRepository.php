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

namespace Augias\BillBundle\Repository;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Entity\BillCreditAllocation;
use Augias\BillBundle\Entity\BillPayment;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Entity\Client;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function trim;
use function usort;

/**
 * @extends EntityRepository<Bill>
 */
class BillRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Bill::class);
    }

    /**
     * The supplier's purchases a credit note can still be set against: owed
     * on, in its currency — the one it corrects first, then the oldest.
     *
     * @return list<Bill>
     */
    public function findOpenPurchasesFrom(Bill $creditNote): array
    {
        /** @var list<Bill> $purchases */
        $purchases = $this->createQueryBuilder('b')
            ->andWhere('b.supplier = :supplier')
            ->andWhere('b.kind = :purchase')
            ->andWhere('b.status IN (:open)')
            ->andWhere('b.currencyCode = :currency')
            ->setParameter('supplier', $creditNote->getSupplier()->getId(), UlidType::NAME)
            ->setParameter('purchase', BillKind::Invoice->value)
            ->setParameter('open', [BillStatus::Pending->value, BillStatus::Overdue->value])
            ->setParameter('currency', $creditNote->getCurrencyCode())
            ->orderBy('b.issueDate', 'ASC')
            ->getQuery()
            ->getResult();

        $credited = $creditNote->getCreditedBill();

        usort($purchases, static fn (Bill $a, Bill $b): int => ($b === $credited) <=> ($a === $credited));

        return $purchases;
    }

    /**
     * The same supplier's document, recorded already: same number, same date.
     * A supplier may number from 1 again each year; a missing date rules
     * nothing out. The supplier may have been typed in twice, so the name
     * counts too. A cancelled one does not count.
     */
    public function findTwin(Bill $bill): ?Bill
    {
        $number = trim((string) $bill->getBillNumber());

        if ('' === $number) {
            return null;
        }

        $query = $this->createQueryBuilder('b')
            ->join('b.supplier', 's')
            ->andWhere('b.company = :company')
            ->andWhere('s.id = :supplier OR LOWER(s.name) = LOWER(:name)')
            ->andWhere('LOWER(b.billNumber) = LOWER(:number)')
            ->andWhere('b.kind = :kind')
            ->andWhere('b.status != :cancelled')
            ->setParameter('company', $bill->getCompany()->getId(), UlidType::NAME)
            ->setParameter('supplier', $bill->getSupplier()->getId(), UlidType::NAME)
            ->setParameter('name', (string) $bill->getSupplier()->getName())
            ->setParameter('number', $number)
            ->setParameter('kind', $bill->getKind()->value)
            ->setParameter('cancelled', BillStatus::Cancelled->value)
            ->orderBy('b.created', 'ASC')
            ->setMaxResults(1);

        if (null !== $bill->getIssueDate()) {
            $query->andWhere('b.issueDate = :issued OR b.issueDate IS NULL')
                ->setParameter('issued', $bill->getIssueDate(), Types::DATE_IMMUTABLE);
        }

        if (null !== $bill->getId()) {
            $query->andWhere('b.id != :self')
                ->setParameter('self', $bill->getId(), UlidType::NAME);
        }

        return $query->getQuery()->getOneOrNullResult();
    }

    /**
     * Pending bills whose due date has passed — candidates for the overdue
     * cron, meant to run with the company filter disabled, the same as
     * {@see \Augias\InvoiceBundle\Repository\InvoiceRepository::getPendingOverdueInvoices()}.
     *
     * Called by {@see \Augias\BillBundle\Command\MarkOverdueBillsCommand}.
     *
     * Passed, not reached: a bill is not late on the day it falls due. The date
     * is bound as a date for that to hold — `due_date` is a DATE column, and a
     * datetime parameter renders as `2026-03-31 00:00:00`, which SQLite
     * compares as a string against `2026-03-31` and finds greater.
     *
     * @return list<Bill>
     */
    public function getPendingOverdueBills(): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status = :status')
            ->andWhere('b.dueDate IS NOT NULL')
            ->andWhere('b.dueDate < :today')
            ->setParameter('status', BillStatus::Pending->value)
            ->setParameter('today', new DateTimeImmutable('today'), Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    /**
     * Purchases still owed, oldest due date first. A credit note waiting to be
     * used is pending too, but owed by the supplier.
     *
     * The supplier is joined and selected because the caller renders its name
     * for every row, and a lazy proxy per bill would be one query each.
     *
     * @return list<Bill>
     */
    public function getUnpaidBills(?int $limit = 5): array
    {
        return $this->createQueryBuilder('b')
            ->innerJoin('b.supplier', 's')
            ->addSelect('s')
            ->andWhere('b.status IN (:statuses)')
            ->andWhere('b.kind = :purchase')
            ->setParameter('statuses', [BillStatus::Overdue->value, BillStatus::Pending->value])
            ->setParameter('purchase', BillKind::Invoice->value)
            // Nulls last: a bill with no due date is owed but not late, and it
            // has no business sorting ahead of one that is.
            ->orderBy('CASE WHEN b.dueDate IS NULL THEN 1 ELSE 0 END', 'ASC')
            ->addOrderBy('b.dueDate', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Purchases in that status, credit notes left out.
     */
    public function countByStatus(BillStatus $status): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->andWhere('b.status = :status')
            ->andWhere('b.kind = :purchase')
            ->setParameter('status', $status->value)
            ->setParameter('purchase', BillKind::Invoice->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * What is still owed to suppliers, or to one of them, per currency, in
     * minor units.
     *
     * Three queries rather than one, and deliberately: a Bill has no balance
     * column — what is left to pay is the total minus the payments recorded
     * against it and the credit notes set against it — and joining those in to
     * subtract them would multiply each bill's row by their number, inflating
     * the total they were meant to reduce. Summing each side separately cannot
     * fan out.
     *
     * Bills are counted in their own currency and never converted; an exchange
     * rate invented here would be one the books never recorded.
     *
     * @return array<string, BigInteger>
     */
    public function getOutstandingByCurrency(?Client $supplier = null): array
    {
        $entityManager = $this->getEntityManager();

        $billed = $this->sumByCurrency($entityManager->createQueryBuilder()->select('SUM(b.totalAmount) AS total')->from(Bill::class, 'b'), $supplier);
        $paid = $this->sumByCurrency($entityManager->createQueryBuilder()->select('SUM(p.amount) AS total')->from(BillPayment::class, 'p')->innerJoin('p.bill', 'b'), $supplier);
        $credited = $this->sumByCurrency($entityManager->createQueryBuilder()->select('SUM(c.amount) AS total')->from(BillCreditAllocation::class, 'c')->innerJoin('c.bill', 'b'), $supplier);

        $outstanding = [];

        foreach ($billed as $currency => $total) {
            $balance = $total
                ->minus($paid[$currency] ?? BigInteger::zero())
                ->minus($credited[$currency] ?? BigInteger::zero());

            // Overpaid is not negative money owed. Bill::getBalance() takes the
            // same view one bill at a time, and the total has to agree with the
            // rows the user can see under it.
            if ($balance->isNegative()) {
                $balance = BigInteger::zero();
            }

            if (! $balance->isZero()) {
                $outstanding[$currency] = $balance;
            }
        }

        return $outstanding;
    }

    /**
     * @param QueryBuilder $sum a "total" over the purchases aliased "b"
     *
     * @return array<string, BigInteger> over the purchases still owed on
     */
    private function sumByCurrency(QueryBuilder $sum, ?Client $supplier): array
    {
        $sum->addSelect('b.currencyCode AS currencyCode')
            ->andWhere('b.status IN (:statuses)')
            ->andWhere('b.kind = :purchase')
            ->setParameter('statuses', [BillStatus::Overdue->value, BillStatus::Pending->value])
            ->setParameter('purchase', BillKind::Invoice->value)
            ->groupBy('b.currencyCode');

        if ($supplier instanceof Client) {
            $sum->andWhere('b.supplier = :supplier')
                ->setParameter('supplier', $supplier->getId(), UlidType::NAME);
        }

        $totals = [];

        foreach ($sum->getQuery()->getArrayResult() as $row) {
            if ('' !== (string) $row['currencyCode'] && null !== $row['total']) {
                $totals[(string) $row['currencyCode']] = BigInteger::of($row['total']);
            }
        }

        return $totals;
    }
}
