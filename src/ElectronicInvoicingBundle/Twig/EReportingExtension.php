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

namespace Augias\ElectronicInvoicingBundle\Twig;

use Augias\BillBundle\Entity\Bill;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicReport;
use Augias\ElectronicInvoicingBundle\Enum\ReportedSales;
use Augias\ElectronicInvoicingBundle\Enum\ReportKind;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicReportManager;
use Augias\ElectronicInvoicingBundle\Manager\ForeignPurchaseBuilder;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Augias\ElectronicInvoicingBundle\Manager\ReportDataBuilder;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicInvoiceProviderRegistry;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicReporterInterface;
use Augias\ElectronicInvoicingBundle\Reform\SalesReporting;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicInvoiceProviderSettingRepository;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicReportRepository;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use DateTimeImmutable;
use DateTimeInterface;
use Symfony\Component\Uid\Ulid;
use Twig\Attribute\AsTwigFunction;
use function in_array;

/**
 * Where a document to a private individual, or to a business abroad, stands in e-reporting, for its
 * page: reported, failed, or waiting for the next run.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Twig\EReportingExtensionTest
 */
final readonly class EReportingExtension
{
    public function __construct(
        private ReportDataBuilder $builder,
        private ElectronicInvoiceProviderSettingRepository $settings,
        private ElectronicInvoiceProviderRegistry $providers,
        private ElectronicReportRepository $reports,
        private SalesReporting $salesReporting,
        private ForeignSaleBuilder $foreignSales,
        private ForeignPurchaseBuilder $foreignPurchases,
    ) {
    }

    /**
     * Null when the document is not e-reported: a business in France, a draft,
     * or no platform that takes e-reporting. Otherwise the record of its
     * filing, which is null until the hourly run has filed it, and whether
     * that run will: not with reporting off, nor for a document dated before
     * it was switched on.
     *
     * @return array{report: ?ElectronicReport, waiting: bool, switchedOn: bool, sales: ReportedSales, texts: string}|null
     */
    #[AsTwigFunction(name: 'ereporting_state')]
    public function state(Invoice | CreditNote | Bill $document): ?array
    {
        if ($document instanceof Bill) {
            return $this->purchaseState($document);
        }

        $id = $document->getId();
        $sales = match (true) {
            $this->builder->isPrivateIndividual($document->getClient()) => ReportedSales::PrivateIndividuals,
            $this->foreignSales->isBusinessAbroad($document->getClient()) => ReportedSales::BusinessesAbroad,
            default => null,
        };

        if (! $id instanceof Ulid || ! $sales instanceof ReportedSales || ! $this->isIssued($document)) {
            return null;
        }

        $setting = $this->settings->findActiveForCompany($document->getCompany()->getId());

        if (! $setting instanceof ElectronicInvoiceProviderSetting || ! $this->providers->get($setting->getProvider()) instanceof ElectronicReporterInterface) {
            return null;
        }

        $report = $this->reports->findForSource($document->getCompany()->getId(), $document instanceof CreditNote ? ReportKind::CreditNote : ReportKind::Transaction, $id);

        // Exempt care: nothing to declare, unless it was before the ground was set.
        if (! $report instanceof ElectronicReport && ! $this->salesReporting->concerns($sales, $document->getCompany())) {
            return null;
        }

        $from = $this->salesReporting->startsOn($sales, $document->getCompany(), $setting);
        $date = $document instanceof CreditNote ? $document->getCreditNoteDate() : $document->getInvoiceDate();

        return [
            'waiting' => $from instanceof DateTimeImmutable && $date->format('Y-m-d') >= $from->format('Y-m-d'),
            'sales' => $sales,
            'switchedOn' => $from instanceof DateTimeImmutable,
            'report' => $report,
            'texts' => 'einvoicing.ereporting.invoice.',
        ];
    }

    /**
     * A purchase from a business abroad, declared by the company as buyer:
     * not an import, nor one the platform brought in (it knows of it).
     * Dated as the hourly run reads it: on the invoice, or else on its
     * receipt.
     *
     * @return array{report: ?ElectronicReport, waiting: bool, switchedOn: bool, sales: ReportedSales, texts: string}|null
     */
    private function purchaseState(Bill $bill): ?array
    {
        $id = $bill->getId();

        if (! $id instanceof Ulid || ! $this->foreignPurchases->concerns($bill) || $this->foreignPurchases->isImport($bill)) {
            return null;
        }

        $setting = $this->settings->findActiveForCompany($bill->getCompany()->getId());

        if (! $setting instanceof ElectronicInvoiceProviderSetting || ! $this->providers->get($setting->getProvider()) instanceof ElectronicReporterInterface) {
            return null;
        }

        $from = $this->salesReporting->startsOn(ReportedSales::PurchasesAbroad, $bill->getCompany(), $setting);
        $date = $bill->getIssueDate() ?? $bill->getReceivedDate();

        return [
            'waiting' => $from instanceof DateTimeImmutable && $date instanceof DateTimeInterface && $date->format('Y-m-d') >= $from->format('Y-m-d'),
            'sales' => ReportedSales::PurchasesAbroad,
            'switchedOn' => $from instanceof DateTimeImmutable,
            'report' => $this->reports->findForSource($bill->getCompany()->getId(), ReportKind::Purchase, $id),
            'texts' => 'einvoicing.ereporting.purchase.',
        ];
    }

    private function isIssued(Invoice | CreditNote $document): bool
    {
        return $document instanceof CreditNote
            ? $document->isIssued()
            : in_array($document->getStatus(), ElectronicReportManager::ISSUED, true);
    }
}
