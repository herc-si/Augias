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

namespace Augias\ElectronicInvoicingBundle\Manager;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Entity\BillPayment;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicReport;
use Augias\ElectronicInvoicingBundle\Enum\ElectronicInvoicingProblem;
use Augias\ElectronicInvoicingBundle\Enum\ReceiptResponse;
use Augias\ElectronicInvoicingBundle\Enum\ReportedSales;
use Augias\ElectronicInvoicingBundle\Enum\ReportKind;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicBuyerDirectoryInterface;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicInvoiceProviderRegistry;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicReporterInterface;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdpProvider;
use Augias\ElectronicInvoicingBundle\Reform\SalesReporting;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicInvoiceProviderSettingRepository;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicReportRepository;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteAllocation;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\AllocationKind;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function implode;
use function in_array;
use function trim;

/**
 * Reports what a company sold to private individuals — and was paid for it,
 * and credited and paid back — through the platform in use, for the tax
 * administration's e-reporting; and
 * marks the invoices it sent electronically as paid (fr:212) as the money
 * comes in, where the VAT falls due on payment.
 *
 * From the day the platform was set up, never before: e-reporting starts
 * when the company does it, and history is not the platform's to receive.
 * Sales to private individuals, and to businesses abroad, only once the
 * company switched their reporting on ({@see SalesReporting}), each from its
 * own day.
 * Each invoice and each payment is reported once; one that failed is tried
 * again the next time round. The platform aggregates and passes the data on
 * on its own schedule, so an hour's delay costs nothing.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Manager\ElectronicReportManagerTest
 */
final readonly class ElectronicReportManager
{
    /**
     * Every invoice that was handed over: a credited one too — the sale was
     * made, and the credit note that took it back is reported on its own.
     */
    public const array ISSUED = [InvoiceStatus::Pending, InvoiceStatus::Overdue, InvoiceStatus::Paid, InvoiceStatus::Credited];

    public function __construct(
        private ElectronicInvoiceProviderSettingRepository $settings,
        private ElectronicInvoiceProviderRegistry $providers,
        private ElectronicReportRepository $reports,
        private ReportDataBuilder $builder,
        private EntityManagerInterface $entityManager,
        private ElectronicInvoicingAlerts $alerts,
        private ClockInterface $clock,
        private SalesReporting $salesReporting,
        private ForeignSaleBuilder $foreignSales,
        private ForeignPurchaseBuilder $foreignPurchases,
    ) {
    }

    /**
     * @return array{reported: int, failed: int}
     */
    public function reportPending(Company $company): array
    {
        $setting = $this->settings->findActiveForCompany($company->getId());
        $reporter = $setting instanceof ElectronicInvoiceProviderSetting ? $this->providers->get($setting->getProvider()) : null;

        if (! $reporter instanceof ElectronicReporterInterface || ! $setting instanceof ElectronicInvoiceProviderSetting) {
            return ['reported' => 0, 'failed' => 0];
        }

        $since = $setting->getCreated() ?? new DateTimeImmutable('today');
        $stats = ['reported' => 0, 'failed' => 0];

        $from = $this->salesReporting->startsOn(ReportedSales::PrivateIndividuals, $company, $setting);

        if ($from instanceof DateTimeImmutable) {
            $this->reportPrivateSales($company, $setting, $reporter, $from, $stats);
        }

        $from = $this->salesReporting->startsOn(ReportedSales::BusinessesAbroad, $company, $setting);

        if ($from instanceof DateTimeImmutable) {
            $this->reportSalesAbroad($company, $setting, $reporter, $from, $stats);
        }

        $from = $this->salesReporting->startsOn(ReportedSales::PurchasesAbroad, $company, $setting);

        if ($from instanceof DateTimeImmutable) {
            $this->reportPurchasesAbroad($company, $setting, $reporter, $from, $stats);
        }

        foreach ($this->paymentsOnSentInvoices($company, $since, $setting->getProvider()) as [$payment, $invoiceReference]) {
            $data = $this->builder->paymentReceived($payment);

            if (null === $data || $this->buyerUnreachable($reporter, $setting, $payment)) {
                continue;
            }

            $events = $this->file($company, $setting, ReportKind::PaymentReceived, $payment->getId(), $stats, static fn (): array => $reporter->reportPaymentReceived($setting->getSettings(), $invoiceReference, $data), $payment->getInvoice());

            $this->markPaid($payment->getInvoice(), $setting->getProvider(), $invoiceReference, $events);
        }

        foreach ($this->billPaymentsOnReceivedInvoices($company, $since, $setting->getProvider()) as [$billPayment, $invoiceReference]) {
            $amount = $billPayment->getAmount()->toBigDecimal()->dividedBy(100, 2, RoundingMode::HalfEven)->__toString();

            $this->file($company, $setting, ReportKind::PaymentSent, $billPayment->getId(), $stats, static fn (): array => $reporter->reportPaymentSent(
                $setting->getSettings(),
                $invoiceReference,
                $billPayment->getPaidDate(),
                $billPayment->getCurrencyCode(),
                $amount,
            ));
        }

        $this->entityManager->flush();

        return $stats;
    }

    /**
     * What e-reporting declares, for a company that switched it on: what it
     * sold to private individuals from $from, was paid, credited and paid back.
     *
     * @param array{reported: int, failed: int} $stats
     */
    private function reportPrivateSales(Company $company, ElectronicInvoiceProviderSetting $setting, ElectronicReporterInterface $reporter, DateTimeImmutable $from, array &$stats): void
    {
        foreach ($this->invoicesToReport($company, $from, $this->builder->isPrivateIndividual(...)) as $invoice) {
            $transactions = $this->builder->transactions($invoice);

            if ([] === $transactions) {
                continue;
            }

            $this->file($company, $setting, ReportKind::Transaction, $invoice->getId(), $stats, static fn (): array => $reporter->reportTransactions($setting->getSettings(), $transactions), $invoice);
        }

        foreach ($this->paymentsToReport($company, $from, $this->builder->isPrivateIndividual(...)) as $payment) {
            $data = $this->builder->payment($payment);

            if (null === $data) {
                continue;
            }

            $this->file($company, $setting, ReportKind::Payment, $payment->getId(), $stats, static fn (): array => $reporter->reportPayments($setting->getSettings(), [$data]), $payment->getInvoice());
        }

        foreach ($this->creditNotesToReport($company, $from, $this->builder->isPrivateIndividual(...)) as $creditNote) {
            $transactions = $this->builder->transactions($creditNote);

            if ([] === $transactions) {
                continue;
            }

            $this->file($company, $setting, ReportKind::CreditNote, $creditNote->getId(), $stats, static fn (): array => $reporter->reportTransactions($setting->getSettings(), $transactions));
        }

        foreach ($this->refundsToReport($company, $from, $this->builder->isPrivateIndividual(...)) as $allocation) {
            $data = $this->builder->refund($allocation);

            if (null === $data) {
                continue;
            }

            $this->file($company, $setting, ReportKind::Refund, $allocation->getId(), $stats, static fn (): array => $reporter->reportPayments($setting->getSettings(), [$data]));
        }
    }

    /**
     * The same for sales to businesses abroad, document by document. One that
     * lacks something — the client's VAT number — is a failure the company is
     * told about, and goes out once it is filled in.
     *
     * @param array{reported: int, failed: int} $stats
     */
    private function reportSalesAbroad(Company $company, ElectronicInvoiceProviderSetting $setting, ElectronicReporterInterface $reporter, DateTimeImmutable $from, array &$stats): void
    {
        $abroad = $this->foreignSales->isBusinessAbroad(...);

        foreach ($this->invoicesToReport($company, $from, $abroad) as $invoice) {
            $this->fileAbroad($company, $setting, $reporter, ReportKind::Transaction, $invoice, $stats);
        }

        foreach ($this->creditNotesToReport($company, $from, $abroad) as $creditNote) {
            $this->fileAbroad($company, $setting, $reporter, ReportKind::CreditNote, $creditNote, $stats);
        }

        foreach ($this->paymentsToReport($company, $from, $abroad) as $payment) {
            $invoice = $payment->getInvoice();
            $data = $this->foreignSales->payment($payment);

            // A payment names its invoice: one never reported means nothing.
            if (null === $data || ! $invoice instanceof Invoice || ! $this->isReported($company, ReportKind::Transaction, $invoice->getId())) {
                continue;
            }

            $this->file($company, $setting, ReportKind::Payment, $payment->getId(), $stats, fn (): array => $reporter->reportForeignPayment($setting->getSettings(), $this->foreignSales->number($invoice), $this->foreignSales->date($invoice), $data), $invoice);
        }

        foreach ($this->refundsToReport($company, $from, $abroad) as $allocation) {
            $creditNote = $allocation->getCreditNote();
            $data = $this->foreignSales->refund($allocation);

            if (null === $data || ! $this->isReported($company, ReportKind::CreditNote, $creditNote->getId())) {
                continue;
            }

            $this->file($company, $setting, ReportKind::Refund, $allocation->getId(), $stats, fn (): array => $reporter->reportForeignPayment($setting->getSettings(), $this->foreignSales->number($creditNote), $this->foreignSales->date($creditNote), $data));
        }
    }

    /**
     * What the company bought from businesses abroad from $from, as the
     * buyer: purchases and suppliers' credit notes. One that cannot be
     * declared yet — no supplier VAT number, no rate its VAT comes to — is
     * told about, and goes out once corrected.
     *
     * @param array{reported: int, failed: int} $stats
     */
    private function reportPurchasesAbroad(Company $company, ElectronicInvoiceProviderSetting $setting, ElectronicReporterInterface $reporter, DateTimeImmutable $from, array &$stats): void
    {
        /** @var list<Bill> $bills */
        $bills = $this->entityManager->getRepository(Bill::class)->createQueryBuilder('b')
            ->andWhere('b.company = :company')
            ->andWhere('b.issueDate >= :since OR (b.issueDate IS NULL AND b.receivedDate >= :since)')
            ->setParameter('company', $company->getId(), UlidType::NAME)
            ->setParameter('since', $from->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        foreach ($bills as $bill) {
            if (! $this->foreignPurchases->concerns($bill)) {
                continue;
            }

            try {
                $data = $this->foreignPurchases->purchase($bill);
                $send = static fn (): array => null === $data ? [] : $reporter->reportForeignPurchase($setting->getSettings(), $data);
            } catch (ForeignSaleException $e) {
                $data = $e;
                $send = static fn (): array => throw $e;
            }

            if (null !== $data) {
                $this->file($company, $setting, ReportKind::Purchase, $bill->getId(), $stats, $send);
            }
        }
    }

    /**
     * @param array{reported: int, failed: int} $stats
     */
    private function fileAbroad(Company $company, ElectronicInvoiceProviderSetting $setting, ElectronicReporterInterface $reporter, ReportKind $kind, Invoice | CreditNote $document, array &$stats): void
    {
        // Sent electronically while the client had a SIREN: the platform has it.
        foreach ($document->getElectronicInvoiceSubmissions() as $submission) {
            if ($submission->isSuccess()) {
                return;
            }
        }

        try {
            $data = $this->foreignSales->invoice($document);
            $send = static fn (): array => null === $data ? [] : $reporter->reportForeignInvoice($setting->getSettings(), $data);
        } catch (ForeignSaleException $e) {
            $data = $e;
            $send = static fn (): array => throw $e;
        }

        if (null !== $data) {
            $this->file($company, $setting, $kind, $document->getId(), $stats, $send, $document instanceof Invoice ? $document : null);
        }
    }

    private function isReported(Company $company, ReportKind $kind, ?Ulid $sourceId): bool
    {
        // Filed a moment ago, in this same run: not in the database yet.
        $this->entityManager->flush();

        return $sourceId instanceof Ulid && true === $this->reports->findForSource($company->getId(), $kind, $sourceId)?->isSuccess();
    }

    /**
     * @param array{reported: int, failed: int} $stats
     * @param callable(): list<string>          $send
     *
     * @return list<string> What the platform stored, when sent just now
     */
    private function file(Company $company, ElectronicInvoiceProviderSetting $setting, ReportKind $kind, ?Ulid $sourceId, array &$stats, callable $send, ?Invoice $invoice = null): array
    {
        if (! $sourceId instanceof Ulid) {
            return [];
        }

        $report = $this->reports->findForSource($company->getId(), $kind, $sourceId);

        if ($report instanceof ElectronicReport && $report->isSuccess()) {
            return [];
        }

        $first = ! $report instanceof ElectronicReport;

        if (! $report instanceof ElectronicReport) {
            $report = new ElectronicReport($kind, $sourceId, $setting->getProvider());
            $report->setCompany($company);
            $this->entityManager->persist($report);
        }

        try {
            $ids = $send();
            $report->succeeded(implode(',', $ids));
            ++$stats['reported'];

            return $ids;
        } catch (RuntimeException $e) {
            $report->failed($e->getMessage());
            ++$stats['failed'];

            // Tried again every hour: told the first time, not each time.
            if ($first) {
                $this->alerts->raise(
                    $company,
                    match ($kind) {
                        ReportKind::PaymentReceived => ElectronicInvoicingProblem::PaymentStatusFailed,
                        ReportKind::PaymentSent => ElectronicInvoicingProblem::PaymentSentFailed,
                        default => ElectronicInvoicingProblem::ReportFailed,
                    },
                    $invoice,
                    $e->getMessage(),
                );
            }
        }

        return [];
    }

    /**
     * Issued invoices to the clients concerned, dated from the day reporting
     * started.
     *
     * @param callable(?Client): bool $concerns
     *
     * @return iterable<Invoice>
     */
    private function invoicesToReport(Company $company, DateTimeImmutable $since, callable $concerns): iterable
    {
        /** @var list<Invoice> $invoices */
        $invoices = $this->entityManager->getRepository(Invoice::class)->createQueryBuilder('i')
            ->andWhere('i.company = :company')
            ->andWhere(InvoiceRepository::isASale('i'))
            ->andWhere('i.invoiceDate >= :since')
            ->setParameter('company', $company->getId(), UlidType::NAME)
            ->setParameter('since', $since->setTime(0, 0), 'date_immutable')
            ->getQuery()
            ->getResult();

        foreach ($invoices as $invoice) {
            if ($concerns($invoice->getClient())) {
                yield $invoice;
            }
        }
    }

    /**
     * Credit notes issued to the clients concerned, dated from the day
     * reporting started — a draft has been handed to no one.
     *
     * @param callable(?Client): bool $concerns
     *
     * @return iterable<CreditNote>
     */
    private function creditNotesToReport(Company $company, DateTimeImmutable $since, callable $concerns): iterable
    {
        /** @var list<CreditNote> $creditNotes */
        $creditNotes = $this->entityManager->getRepository(CreditNote::class)->createQueryBuilder('c')
            ->andWhere('c.company = :company')
            ->andWhere('c.status IN (:issued)')
            ->andWhere('c.creditNoteDate >= :since')
            ->setParameter('company', $company->getId(), UlidType::NAME)
            ->setParameter('issued', [CreditNoteStatus::Issued, CreditNoteStatus::Settled])
            ->setParameter('since', $since->setTime(0, 0), 'date_immutable')
            ->getQuery()
            ->getResult();

        foreach ($creditNotes as $creditNote) {
            if ($concerns($creditNote->getClient())) {
                yield $creditNote;
            }
        }
    }

    /**
     * Credit notes paid back to the clients concerned since reporting started.
     *
     * @param callable(?Client): bool $concerns
     *
     * @return iterable<CreditNoteAllocation>
     */
    private function refundsToReport(Company $company, DateTimeImmutable $since, callable $concerns): iterable
    {
        /** @var list<CreditNoteAllocation> $allocations */
        $allocations = $this->entityManager->getRepository(CreditNoteAllocation::class)->createQueryBuilder('a')
            ->andWhere('a.company = :company')
            ->andWhere('a.kind = :refund')
            ->andWhere('a.allocatedOn >= :since')
            ->setParameter('company', $company->getId(), UlidType::NAME)
            ->setParameter('refund', AllocationKind::Refund)
            ->setParameter('since', $since->setTime(0, 0), 'date_immutable')
            ->getQuery()
            ->getResult();

        foreach ($allocations as $allocation) {
            if ($concerns($allocation->getCreditNote()->getClient())) {
                yield $allocation;
            }
        }
    }

    /**
     * Money received from the clients concerned since reporting started.
     *
     * @param callable(?Client): bool $concerns
     *
     * @return iterable<Payment>
     */
    private function paymentsToReport(Company $company, DateTimeImmutable $since, callable $concerns): iterable
    {
        foreach ($this->paymentsSince($company, $since) as $payment) {
            if ($concerns($payment->getInvoice()?->getClient())) {
                yield $payment;
            }
        }
    }

    /**
     * The paid status Augias has just given the invoice on the platform, on
     * the invoice at once: it waited for the next hourly read of the
     * platform, and a paid invoice read "pending" in between (FACT-29-2026,
     * app-test, 03/12/2026). Under the id the platform gave the event, so
     * that read finds it already there.
     *
     * @param list<string> $events
     */
    private function markPaid(?Invoice $invoice, string $provider, string $invoiceReference, array $events): void
    {
        if ([] === $events || ! $invoice instanceof Invoice) {
            return;
        }

        foreach ($invoice->getElectronicInvoiceSubmissions() as $submission) {
            if ($provider !== $submission->getProvider() || $invoiceReference !== $submission->getExternalReference()) {
                continue;
            }

            foreach ($events as $event) {
                $submission->recordEvent($event, SuperPdpProvider::PAID_STATUS_CODE, $this->clock->now());
            }

            if (! in_array($submission->getStatusCode(), SuperPdpProvider::REJECTED_STATUS_CODES, true)) {
                $submission->setStatusCode(SuperPdpProvider::PAID_STATUS_CODE);
            }
        }
    }

    /**
     * Money received since reporting started on invoices that went out
     * through the provider in use, with the provider's id for each invoice:
     * the status goes on that invoice, where the other party sees it too.
     *
     * @return iterable<array{0: Payment, 1: string}>
     */
    private function paymentsOnSentInvoices(Company $company, DateTimeImmutable $since, string $provider): iterable
    {
        foreach ($this->paymentsSince($company, $since) as $payment) {
            $reference = null;

            foreach ($payment->getInvoice()?->getElectronicInvoiceSubmissions() ?? [] as $submission) {
                if ($submission->isSuccess() && $provider === $submission->getProvider() && null !== $submission->getExternalReference()) {
                    $reference = $submission->getExternalReference();
                }
            }

            if (null !== $reference) {
                yield [$payment, $reference];
            }
        }
    }

    /**
     * A buyer the directory does not list cannot be told its invoice was paid
     * — SUPER PDP answers « L'adresse électronique (MDT-73) est invalide » —
     * and the invoice page already says so (27/11/2026). Not tried, so not
     * an alert; asked again each hour for a month, in case it registers.
     */
    private function buyerUnreachable(ElectronicReporterInterface $reporter, ElectronicInvoiceProviderSetting $setting, Payment $payment): bool
    {
        $buyer = $payment->getInvoice()?->getClient();

        if (! $reporter instanceof ElectronicBuyerDirectoryInterface || ! $buyer instanceof Client) {
            return false;
        }

        // Past a month, the directory is no longer asked: an address found
        // in the meantime, for another invoice, is still used.
        $completed = $payment->getCompleted();

        if ($completed instanceof DateTimeImmutable && $completed < new DateTimeImmutable('-1 month')) {
            return ! $this->hasElectronicAddress($buyer);
        }

        return false === $reporter->buyerReachable($setting->getSettings(), $buyer);
    }

    private function hasElectronicAddress(Client $buyer): bool
    {
        foreach ($buyer->getTaxIdentifiers() as $identifier) {
            if ($identifier->getLabel() === TaxIdentifierType::ELECTRONIC_ADDRESS && '' !== trim((string) $identifier->getValue())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Payments of purchases received through $provider: what the supplier is
     * told was paid (fr:211). Paying a purchase never answered accepts it, so
     * it counts too. Not a refused or disputed one — nothing is owed on the
     * first, nothing settled on the second.
     *
     * @return iterable<array{BillPayment, string}>
     */
    private function billPaymentsOnReceivedInvoices(Company $company, DateTimeImmutable $since, string $provider): iterable
    {
        /** @var list<BillPayment> $payments */
        $payments = $this->entityManager->getRepository(BillPayment::class)->createQueryBuilder('p')
            ->innerJoin('p.bill', 'b')
            ->innerJoin('b.electronicInvoiceReceipt', 'r')
            ->andWhere('b.company = :company')
            ->andWhere('r.provider = :provider')
            ->andWhere('r.statusCode IS NULL OR r.statusCode NOT IN (:unsettled)')
            ->andWhere('p.paidDate >= :since')
            ->setParameter('company', $company->getId(), UlidType::NAME)
            ->setParameter('provider', $provider)
            ->setParameter('unsettled', [ReceiptResponse::Disputed->value, ReceiptResponse::Refused->value])
            ->setParameter('since', $since->setTime(0, 0), Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        foreach ($payments as $payment) {
            $receipt = $payment->getBill()->getElectronicInvoiceReceipt();

            if (null !== $receipt) {
                yield [$payment, $receipt->getExternalReference()];
            }
        }
    }

    /**
     * @return list<Payment>
     */
    private function paymentsSince(Company $company, DateTimeImmutable $since): array
    {
        /** @var list<Payment> $payments */
        $payments = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('p')
            ->andWhere('p.company = :company')
            ->andWhere('p.status = :captured')
            ->andWhere('p.completed >= :since')
            ->andWhere('p.invoice IS NOT NULL')
            ->setParameter('company', $company->getId(), UlidType::NAME)
            ->setParameter('captured', PaymentStatus::Captured)
            ->setParameter('since', $since->setTime(0, 0))
            ->getQuery()
            ->getResult();

        return $payments;
    }
}
