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

use Augias\AccountingBundle\Entity\AccountingPeriod;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\DeclarationKind;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\AccountingBundle\Exception\UnknownRegimeException;
use Augias\AccountingBundle\Repository\AccountingPeriodRepository;
use Augias\AccountingBundle\Repository\DeclarationRepository;
use Augias\AccountingBundle\Service\AccountingProfileProvider;
use Augias\AccountingBundle\Service\CurrentCompany;
use Augias\AccountingBundle\Service\DeclarationBuilder;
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
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Stripe\StripeSupplier;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use function array_key_last;
use function array_map;
use function array_unique;
use function array_values;
use function ksort;
use function min;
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
 * What was spent without a supplier's bill — the expenses and purchases
 * written by hand in the books — counts with the purchases.
 *
 * What Stripe keeps on the payments of the clients has its own column, by the
 * day of the payment: it never reaches the bank account. The invoice Stripe
 * sends for it, once recorded as a purchase, is the same money: it is taken
 * off the purchases, up to the fees known. Not one said to be for another
 * service, nor what the bank account paid Stripe: fees are kept, not paid.
 *
 * Then what the activity costs on top: the social contributions and the flat
 * income-tax payment of each declared period, and, in franchise en base, the
 * VAT self-assessed on services bought abroad, which the company pays and
 * cannot get back. Each period's sum is spread over its months in proportion
 * to their sales, on which it is owed — even though it is paid after the
 * period ends; a period with no sale in the table keeps it on its last month.
 * A period not yet declared counts for what Augias computes it will owe,
 * flagged as an estimate. The VAT of a company liable to it is neither revenue nor cost,
 * and is left out like the rest of the VAT.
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
        private CurrentCompany $currentCompany,
        private AccountingProfileProvider $profileProvider,
        private AccountingPeriodRepository $periodRepository,
        private DeclarationRepository $declarationRepository,
        private DeclarationBuilder $declarationBuilder,
    ) {
    }

    /**
     * @return array<string, array{months: array<int, array{sales: BigInteger, purchases: BigInteger, fees: BigInteger, contributions: BigInteger, balance: BigInteger, estimated: bool}>, sales: BigInteger, purchases: BigInteger, fees: BigInteger, feesBilled: BigInteger, contributions: BigInteger, estimated: BigInteger, balance: BigInteger}> keyed by currency code, months 1 to 12; `estimated` is the part of the contributions not declared yet, `feesBilled` the part of the fees also recorded as purchases, taken off these
     */
    public function forYear(int $year, string $basis = self::CASH, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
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

        /** @var array<string, array<int, BigInteger>> $billedByStripe by currency and month */
        $billedByStripe = [];
        $addPurchase = static function (string $currency, DateTimeInterface $date, BigInteger $amount, bool $stripeFees) use ($add, &$billedByStripe): void {
            $add($currency, $date, 'purchases', $amount);

            if ($stripeFees) {
                $month = (int) $date->format('n');
                $billedByStripe[$currency][$month] = ($billedByStripe[$currency][$month] ?? BigInteger::zero())->plus($amount);
            }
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
                $addPurchase($bill->getCurrencyCode(), $date, $bill->isCreditNote() ? $cost->negated() : $cost, $this->isForStripeFees($bill));
            }
        } else {
            foreach ($this->received($from, $to) as $line) {
                $add($line['currency'], $line['date'], 'sales', $line['revenue']);
            }

            foreach ($this->refundedToClients($from, $to) as $line) {
                $add($line['currency'], $line['date'], 'sales', $line['revenue']->negated());
            }

            foreach ($this->paidToSuppliers($from, $to) as $payment) {
                $addPurchase($payment->getCurrencyCode(), $payment->getPaidDate(), $this->cost($payment->getBill(), $payment->getAmount(), $purchaseVatIsCost), $this->isForStripeFees($payment->getBill()));
            }

            foreach ($this->refundedBySuppliers($from, $to) as $refund) {
                $creditNote = $refund->getCreditNote();
                $addPurchase($creditNote->getCurrencyCode(), $refund->getAllocatedOn(), $this->cost($creditNote, $refund->getAmount(), $purchaseVatIsCost)->negated(), $this->isForStripeFees($creditNote));
            }
        }

        foreach ($this->manualEntries($from, $to) as $entry) {
            // Money of one's own, in or out of the professional account.
            if ($entry->getHeading()?->isOutsideTheActivity() === true) {
                continue;
            }

            $net = $entry->getNetAmount();
            $counted = $purchaseVatIsCost || null === $net ? $entry->getAmount() : $net;

            if ($entry->getBook() === LedgerBook::Revenue) {
                $add($entry->getCurrencyCode(), $entry->getEntryDate(), 'sales', $counted->toBigInteger());
            } else {
                $addPurchase($entry->getCurrencyCode(), $entry->getEntryDate(), $counted->toBigInteger(), $entry->isStripeFees() && $entry->getSource() === LedgerEntrySource::Manual && StripeSupplier::isNamedIn($entry->getCounterpartyName()));
            }
        }

        // The invoice of last December's fees is recorded in January.
        $lastDecember = [];

        foreach ($this->fees($from->modify('-1 month'), $to) as $line) {
            if ($line['date'] < $from) {
                $lastDecember[$line['currency']] = ($lastDecember[$line['currency']] ?? BigInteger::zero())->plus($line['fee']);

                continue;
            }

            $add($line['currency'], $line['date'], 'fees', $line['fee']);
        }

        foreach ($billedByStripe as $currency => $months) {
            $report[$currency] = $this->countFeesOnce($report[$currency] ?? $this->emptyTable(), $months, $lastDecember[$currency] ?? BigInteger::zero());
        }

        foreach ($this->contributions($year, $today) as $line) {
            $currency = $line['currency'];
            $report[$currency] ??= $this->emptyTable();

            foreach ($this->spread($line['amount'], $line['first'], $line['last'], $report[$currency]['months']) as $month => $amount) {
                $report[$currency]['months'][$month]['contributions'] = $report[$currency]['months'][$month]['contributions']->plus($amount);
                $report[$currency]['months'][$month]['estimated'] = $report[$currency]['months'][$month]['estimated'] || $line['estimated'];
            }

            if ($line['estimated']) {
                $report[$currency]['estimated'] = $report[$currency]['estimated']->plus($line['amount']);
            }
        }

        foreach ($report as $currency => $table) {
            foreach ($table['months'] as $month => $row) {
                $row['balance'] = $row['sales']->minus($row['purchases'])->minus($row['fees'])->minus($row['contributions']);
                $table['months'][$month] = $row;
                $table['sales'] = $table['sales']->plus($row['sales']);
                $table['purchases'] = $table['purchases']->plus($row['purchases']);
                $table['fees'] = $table['fees']->plus($row['fees']);
                $table['contributions'] = $table['contributions']->plus($row['contributions']);
            }

            $table['balance'] = $table['sales']->minus($table['purchases'])->minus($table['fees'])->minus($table['contributions']);
            $report[$currency] = $table;
        }

        ksort($report);

        return $report;
    }

    /**
     * @return array{months: array<int, array{sales: BigInteger, purchases: BigInteger, fees: BigInteger, contributions: BigInteger, balance: BigInteger, estimated: bool}>, sales: BigInteger, purchases: BigInteger, fees: BigInteger, feesBilled: BigInteger, contributions: BigInteger, estimated: BigInteger, balance: BigInteger}
     */
    private function emptyTable(): array
    {
        $zero = BigInteger::zero();

        $months = [];

        foreach (range(1, 12) as $month) {
            $months[$month] = ['sales' => $zero, 'purchases' => $zero, 'fees' => $zero, 'contributions' => $zero, 'balance' => $zero, 'estimated' => false];
        }

        return ['months' => $months, 'sales' => $zero, 'purchases' => $zero, 'fees' => $zero, 'feesBilled' => $zero, 'contributions' => $zero, 'estimated' => $zero, 'balance' => $zero];
    }

    private function isForStripeFees(Bill $bill): bool
    {
        return $bill->isStripeFees() && StripeSupplier::isNamedIn($bill->getSupplier()->getName());
    }

    /**
     * Takes the invoices of Stripe off the purchases, as far as the fees of
     * the year, and of the December before it, already count them.
     *
     * @param array{months: array<int, array{sales: BigInteger, purchases: BigInteger, fees: BigInteger, contributions: BigInteger, balance: BigInteger, estimated: bool}>, sales: BigInteger, purchases: BigInteger, fees: BigInteger, feesBilled: BigInteger, contributions: BigInteger, estimated: BigInteger, balance: BigInteger} $table
     * @param array<int, BigInteger> $billed by month
     * @param BigInteger $left the fees of the December before
     *
     * @return array{months: array<int, array{sales: BigInteger, purchases: BigInteger, fees: BigInteger, contributions: BigInteger, balance: BigInteger, estimated: bool}>, sales: BigInteger, purchases: BigInteger, fees: BigInteger, feesBilled: BigInteger, contributions: BigInteger, estimated: BigInteger, balance: BigInteger}
     */
    private function countFeesOnce(array $table, array $billed, BigInteger $left): array
    {
        foreach ($table['months'] as $row) {
            $left = $left->plus($row['fees']);
        }

        ksort($billed);

        foreach ($billed as $month => $amount) {
            $once = BigInteger::min($amount, $left);

            if ($once->isPositive()) {
                $table['months'][$month]['purchases'] = $table['months'][$month]['purchases']->minus($once);
                $table['feesBilled'] = $table['feesBilled']->plus($once);
                $left = $left->minus($once);
            }
        }

        return $table;
    }

    /**
     * What Stripe kept on the payments received, when it is known.
     *
     * @return list<array{currency: string, date: DateTimeInterface, fee: BigInteger}>
     */
    private function fees(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.currencyCode AS currency', 'p.created AS day', 'p.fee AS fee')
            ->from(Payment::class, 'p')
            ->where('p.fee IS NOT NULL')
            ->andWhere('p.created BETWEEN :from AND :to')
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => ['currency' => (string) $row['currency'], 'date' => $row['day'], 'fee' => BigInteger::of((int) $row['fee'])], $rows);
    }

    /**
     * A period's sum over its months, in proportion to their sales; the
     * rounding left over goes to the last month with sales.
     *
     * @param array<int, array{sales: BigInteger, ...}> $months
     * @return array<int, BigInteger>
     */
    private function spread(BigInteger $amount, int $first, int $last, array $months): array
    {
        $sales = [];

        foreach (range($first, $last) as $month) {
            if ($months[$month]['sales']->isPositive()) {
                $sales[$month] = $months[$month]['sales'];
            }
        }

        $total = BigInteger::sum(BigInteger::zero(), ...array_values($sales));

        if ([] === $sales || ! $total->isPositive()) {
            return [$last => $amount];
        }

        $shares = [];
        $left = $amount;

        foreach ($sales as $month => $monthSales) {
            $shares[$month] = $amount->multipliedBy($monthSales)->dividedBy($total, RoundingMode::Down);
            $left = $left->minus($shares[$month]);
        }

        $shares[array_key_last($shares)] = $shares[array_key_last($shares)]->plus($left);

        return $shares;
    }

    /**
     * What was written in the books by hand or from a bank statement: money
     * received with no invoice in Augias, spending with no bill. What the application writes there mirrors
     * a payment, already counted.
     *
     * @return list<LedgerEntry>
     */
    private function manualEntries(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<LedgerEntry> $entries */
        $entries = $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(LedgerEntry::class, 'e')
            ->where('e.book IN (:books)')
            ->andWhere('e.source IN (:sources)')
            ->andWhere('e.entryDate BETWEEN :from AND :to')
            ->setParameter('books', [LedgerBook::Revenue->value, LedgerBook::Expense->value, LedgerBook::Purchase->value])
            ->setParameter('sources', [LedgerEntrySource::Manual->value, LedgerEntrySource::BankLine->value])
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $entries;
    }

    /**
     * What each period of the year owes on its sales: the figures filed, or,
     * until they are, the ones computed now. Computed only — nothing is
     * stored by looking at a report.
     *
     * @return list<array{currency: string, first: int, last: int, amount: BigInteger, estimated: bool}>
     */
    private function contributions(int $year, DateTimeImmutable $today): array
    {
        $company = $this->currentCompany->get();

        if (null === $company) {
            return [];
        }

        $profile = $this->profileProvider->forCompany($company);

        if (! $profile->isConfigured()) {
            return [];
        }

        $types = array_unique([$profile->declarationPeriodicity, $profile->vatPeriodicity()], SORT_REGULAR);
        $lines = [];

        foreach ($types as $type) {
            foreach ($this->periodRepository->findForYear($company, $type, $year) as $period) {
                if ((int) $period->getEndDate()->format('Y') !== $year || $period->getStartDate() > $today) {
                    continue;
                }

                foreach ($this->declarationBuilder->kindsOwed($profile, $period) as $kind) {
                    // VAT a liable company pays is what it collected: no cost.
                    if ($kind === DeclarationKind::Vat && ! $profile->vatExempt) {
                        continue;
                    }

                    $line = $this->owed($period, $kind, $today);

                    if (null !== $line && ! $line['amount']->isZero()) {
                        $lines[] = $line;
                    }
                }
            }
        }

        return $lines;
    }

    /**
     * @return array{currency: string, first: int, last: int, amount: BigInteger, estimated: bool}|null
     */
    private function owed(AccountingPeriod $period, DeclarationKind $kind, DateTimeImmutable $today): ?array
    {
        $year = (int) $period->getEndDate()->format('Y');
        // A yearly period may begin the year before, under a financial year.
        $first = (int) $period->getStartDate()->format('Y') < $year ? 1 : (int) $period->getStartDate()->format('n');
        // A period still running stops at the current month, the last one the
        // report shows.
        $last = (int) min($period->getEndDate(), $today)->format('n');
        $declaration = $this->declarationRepository->findForPeriod($period, $kind);

        if (null !== $declaration && $declaration->isSubmitted()) {
            return ['currency' => $declaration->getCurrencyCode(), 'first' => $first, 'last' => $last, 'amount' => $declaration->getTotalDue()->toBigInteger(), 'estimated' => false];
        }

        try {
            $result = $this->declarationBuilder->compute($period, $kind);
        } catch (UnknownRegimeException) {
            return null;
        }

        return ['currency' => $result->currencyCode, 'first' => $first, 'last' => $last, 'amount' => $result->totalDue(), 'estimated' => true];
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
            ->where(InvoiceRepository::isASale('i'))
            ->andWhere('i.invoiceDate BETWEEN :from AND :to')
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
