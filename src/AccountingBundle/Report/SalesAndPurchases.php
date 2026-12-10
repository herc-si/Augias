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

namespace Augias\AccountingBundle\Report;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Entity\BillCreditAllocation;
use Augias\BillBundle\Entity\BillPayment;
use Augias\BillBundle\Enum\BillCreditKind;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteAllocation;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\AllocationKind;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use function array_map;
use function ksort;
use function range;
use function sprintf;

/**
 * What came in against what went out, month by month over a calendar year:
 * « j'ai vendu tant, j'ai acheté tant, il me reste tant ».
 *
 * Two bases:
 *
 *  - cash: the money received from clients and paid to suppliers, by the day
 *    it moved, less the refunds either way. The basis of a micro-entreprise's
 *    books, and of the bank balance;
 *  - accrual: the invoices issued and the purchases received, by their date,
 *    less the credit notes.
 *
 * Sales leave out the tax and the disbursements passed on at cost, which are
 * not revenue. Purchases leave out the VAT the company gets back; a company in
 * franchise en base gets none back, and counts what it paid. A payment counts
 * for the share of its document that is revenue, or cost.
 *
 * Drafts and cancelled documents are left out. One table per currency, as
 * amounts in different currencies cannot be added.
 *
 * @see \Augias\AccountingBundle\Tests\Report\SalesAndPurchasesTest
 */
final readonly class SalesAndPurchases
{
    public const string CASH = 'cash';

    public const string ACCRUAL = 'accrual';

    /** @var list<BillStatus> received and standing, a credit note's included */
    private const array RECEIVED = [BillStatus::Pending, BillStatus::Overdue, BillStatus::Paid, BillStatus::Credited, BillStatus::Settled];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SystemConfig $systemConfig,
    ) {
    }

    /**
     * @return array<string, array{months: array<int, array{sales: BigInteger, purchases: BigInteger, balance: BigInteger}>, sales: BigInteger, purchases: BigInteger, balance: BigInteger}> keyed by currency code, months 1 to 12
     */
    public function forYear(int $year, string $basis = self::CASH): array
    {
        $from = new DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year));
        $to = new DateTimeImmutable(sprintf('%04d-12-31 23:59:59', $year));
        // In franchise en base the VAT on a purchase is a cost like the rest.
        $purchaseVatIsCost = $this->systemConfig->isVatExempt();

        $report = [];
        $add = function (string $currency, DateTimeInterface $date, string $side, BigInteger $amount) use (&$report): void {
            $report[$currency] ??= $this->emptyTable();
            $month = (int) $date->format('n');
            $report[$currency]['months'][$month][$side] = $report[$currency]['months'][$month][$side]->plus($amount);
        };

        if (self::ACCRUAL === $basis) {
            foreach ($this->invoices($from, $to) as $line) {
                $add($line['currency'], $line['date'], 'sales', $line['revenue']);
            }

            foreach ($this->creditNotes($from, $to) as $line) {
                $add($line['currency'], $line['date'], 'sales', $line['revenue']->negated());
            }

            foreach ($this->bills($from, $to) as $bill) {
                $date = $bill->getIssueDate() ?? $bill->getReceivedDate();

                if (null === $date) {
                    continue;
                }

                $cost = $this->cost($bill, $bill->getTotalAmount(), $purchaseVatIsCost);
                $add($bill->getCurrencyCode(), $date, 'purchases', $bill->isCreditNote() ? $cost->negated() : $cost);
            }
        } else {
            foreach ($this->received($from, $to) as $line) {
                $add($line['currency'], $line['date'], 'sales', $line['revenue']);
            }

            foreach ($this->refundedToClients($from, $to) as $line) {
                $add($line['currency'], $line['date'], 'sales', $line['revenue']->negated());
            }

            foreach ($this->paidToSuppliers($from, $to) as $payment) {
                $add($payment->getCurrencyCode(), $payment->getPaidDate(), 'purchases', $this->cost($payment->getBill(), $payment->getAmount(), $purchaseVatIsCost));
            }

            foreach ($this->refundedBySuppliers($from, $to) as $refund) {
                $creditNote = $refund->getCreditNote();
                $add($creditNote->getCurrencyCode(), $refund->getAllocatedOn(), 'purchases', $this->cost($creditNote, $refund->getAmount(), $purchaseVatIsCost)->negated());
            }
        }

        foreach ($report as $currency => $table) {
            foreach ($table['months'] as $month => $row) {
                $row['balance'] = $row['sales']->minus($row['purchases']);
                $table['months'][$month] = $row;
                $table['sales'] = $table['sales']->plus($row['sales']);
                $table['purchases'] = $table['purchases']->plus($row['purchases']);
            }

            $table['balance'] = $table['sales']->minus($table['purchases']);
            $report[$currency] = $table;
        }

        ksort($report);

        return $report;
    }

    /**
     * @return array{months: array<int, array{sales: BigInteger, purchases: BigInteger, balance: BigInteger}>, sales: BigInteger, purchases: BigInteger, balance: BigInteger}
     */
    private function emptyTable(): array
    {
        $zero = BigInteger::zero();

        $months = [];

        foreach (range(1, 12) as $month) {
            $months[$month] = ['sales' => $zero, 'purchases' => $zero, 'balance' => $zero];
        }

        return ['months' => $months, 'sales' => $zero, 'purchases' => $zero, 'balance' => $zero];
    }

    /**
     * @return list<array{currency: string, date: DateTimeInterface, revenue: BigInteger}>
     */
    private function invoices(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('c.currencyCode AS currency', 'i.invoiceDate AS day', 'i.total AS total', 'i.tax AS tax', 'i.disbursementTotal AS disbursements')
            ->from(Invoice::class, 'i')
            ->innerJoin('i.client', 'c')
            ->where('i.status NOT IN (:excluded)')
            ->andWhere('i.invoiceDate BETWEEN :from AND :to')
            ->setParameter('excluded', [InvoiceStatus::New->value, InvoiceStatus::Draft->value, InvoiceStatus::Cancelled->value])
            // The column is a DATE: bound as one, or SQLite compares it as text against a date-time.
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        return array_map(fn (array $row): array => ['currency' => (string) $row['currency'], 'date' => $row['day'], 'revenue' => $this->revenue($row)], $rows);
    }

    /**
     * @return list<array{currency: string, date: DateTimeInterface, revenue: BigInteger}>
     */
    private function creditNotes(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('c.currencyCode AS currency', 'n.creditNoteDate AS day', 'n.total AS total', 'n.tax AS tax', 'n.disbursementTotal AS disbursements')
            ->from(CreditNote::class, 'n')
            ->innerJoin('n.client', 'c')
            ->where('n.status IN (:issued)')
            ->andWhere('n.creditNoteDate BETWEEN :from AND :to')
            ->setParameter('issued', [CreditNoteStatus::Issued->value, CreditNoteStatus::Settled->value])
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        return array_map(fn (array $row): array => ['currency' => (string) $row['currency'], 'date' => $row['day'], 'revenue' => $this->revenue($row)], $rows);
    }

    /**
     * Money in: the payments captured, less what was settled from a client's
     * own credit, which is not money coming in.
     *
     * @return list<array{currency: string, date: DateTimeInterface, revenue: BigInteger}>
     */
    private function received(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.currencyCode AS currency', 'p.created AS day', 'p.totalAmount AS amount', 'i.total AS total', 'i.tax AS tax', 'i.disbursementTotal AS disbursements')
            ->from(Payment::class, 'p')
            ->leftJoin('p.invoice', 'i')
            ->leftJoin('p.method', 'm')
            ->where('p.status = :status')
            // `created`, like the other reports: it is always set, `completed` is not.
            ->andWhere('p.created BETWEEN :from AND :to')
            ->andWhere('m.gatewayName IS NULL OR m.gatewayName <> :credit')
            ->setParameter('status', PaymentStatus::Captured->value)
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIME_IMMUTABLE)
            ->setParameter('credit', PaymentMethod::GATEWAY_CREDIT)
            ->getQuery()
            ->getArrayResult();

        return array_map(fn (array $row): array => [
            'currency' => (string) $row['currency'],
            'date' => $row['day'],
            'revenue' => $this->share(BigInteger::of((string) $row['amount']), $row),
        ], $rows);
    }

    /**
     * @return list<array{currency: string, date: DateTimeInterface, revenue: BigInteger}>
     */
    private function refundedToClients(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('c.currencyCode AS currency', 'a.allocatedOn AS day', 'a.amount AS amount', 'n.total AS total', 'n.tax AS tax', 'n.disbursementTotal AS disbursements')
            ->from(CreditNoteAllocation::class, 'a')
            ->innerJoin('a.creditNote', 'n')
            ->innerJoin('n.client', 'c')
            ->where('a.kind = :refund')
            ->andWhere('a.allocatedOn BETWEEN :from AND :to')
            ->setParameter('refund', AllocationKind::Refund->value)
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        return array_map(fn (array $row): array => [
            'currency' => (string) $row['currency'],
            'date' => $row['day'],
            'revenue' => $this->share(BigInteger::of((string) $row['amount']), $row),
        ], $rows);
    }

    /**
     * @return list<Bill>
     */
    private function bills(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<Bill> $bills */
        $bills = $this->entityManager->createQueryBuilder()
            ->select('b')
            ->from(Bill::class, 'b')
            ->where('b.status IN (:received)')
            ->andWhere('(b.issueDate BETWEEN :from AND :to) OR (b.issueDate IS NULL AND b.receivedDate BETWEEN :from AND :to)')
            ->setParameter('received', array_map(static fn (BillStatus $status): string => $status->value, self::RECEIVED))
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $bills;
    }

    /**
     * @return list<BillPayment>
     */
    private function paidToSuppliers(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<BillPayment> $payments */
        $payments = $this->entityManager->createQueryBuilder()
            ->select('p', 'b')
            ->from(BillPayment::class, 'p')
            ->innerJoin('p.bill', 'b')
            ->where('p.paidDate BETWEEN :from AND :to')
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $payments;
    }

    /**
     * @return list<BillCreditAllocation>
     */
    private function refundedBySuppliers(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<BillCreditAllocation> $refunds */
        $refunds = $this->entityManager->createQueryBuilder()
            ->select('a', 'n')
            ->from(BillCreditAllocation::class, 'a')
            ->innerJoin('a.creditNote', 'n')
            ->where('a.kind = :refund')
            ->andWhere('n.kind = :creditNote')
            ->andWhere('a.allocatedOn BETWEEN :from AND :to')
            ->setParameter('refund', BillCreditKind::Refund->value)
            ->setParameter('creditNote', BillKind::CreditNote->value)
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $refunds;
    }

    /**
     * A sales document's revenue: before tax, without the disbursements.
     *
     * @param array<string, mixed> $row
     */
    private function revenue(array $row): BigInteger
    {
        return BigInteger::of((string) ($row['total'] ?? 0))
            ->minus(BigInteger::of((string) ($row['tax'] ?? 0)))
            ->minus(BigInteger::of((string) ($row['disbursements'] ?? 0)));
    }

    /**
     * The revenue in a payment on a sales document: its share of the
     * document's revenue. A payment on no document counts whole.
     *
     * @param array<string, mixed> $document
     */
    private function share(BigInteger $amount, array $document): BigInteger
    {
        $total = BigInteger::of((string) ($document['total'] ?? 0));

        if ($total->isZero()) {
            return $amount;
        }

        return BigDecimal::of($amount)
            ->multipliedBy($this->revenue($document))
            ->dividedBy($total, 0, RoundingMode::HalfUp)
            ->toBigInteger();
    }

    /**
     * The cost in an amount paid on a purchase: its share of the purchase
     * before the VAT the company gets back, or all of it when it gets none
     * back.
     */
    private function cost(Bill $bill, BigNumber $amount, bool $vatIsCost): BigInteger
    {
        $total = $bill->getTotalAmount()->toBigInteger();

        if ($vatIsCost || $total->isZero()) {
            return $amount->toBigInteger();
        }

        return $amount->toBigDecimal()
            ->multipliedBy($bill->getNetAmount())
            ->dividedBy($total, 0, RoundingMode::HalfUp)
            ->toBigInteger();
    }
}
