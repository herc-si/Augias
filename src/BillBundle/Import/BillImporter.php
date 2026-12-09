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

namespace Augias\BillBundle\Import;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Manager\SupplierResolver;
use Augias\BillBundle\Repository\BillRepository;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Storage\DocumentStorage;
use Augias\MoneyBundle\Currency\CurrencyScale;
use Augias\MoneyBundle\Currency\SupportedCurrencies;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Doctrine\ORM\EntityManagerInterface;
use Money\Currency;
use function str_starts_with;

/**
 * Turns a supplier's file, a Factur-X or an ordinary PDF, into a bill to
 * check — a purchase, or a credit note tied to the purchase it corrects.
 *
 * The bill is a draft — the figures are the supplier's, but whether it is a
 * payable of this company is for the user to confirm, as with any bill typed
 * in. The file itself is kept and attached, with the other supporting
 * documents on the attachments volume — not inside the application's own
 * directory, which a container redeploy replaces.
 *
 * An invoice recorded already gives that purchase, not a second one: it only
 * gets the file, if it had none.
 *
 * @see \Augias\BillBundle\Tests\Import\FacturXImportTest
 */
final readonly class BillImporter
{
    public function __construct(
        private FacturXReader $reader,
        private PdfInvoiceReader $pdfReader,
        private SupplierResolver $suppliers,
        private SupplierDetails $supplierDetails,
        private EntityManagerInterface $entityManager,
        private SupportedCurrencies $currencies,
        private DocumentStorage $storage,
        private BillRepository $bills,
        private CurrencyScale $scale = new CurrencyScale(),
    ) {
    }

    /**
     * @throws UnreadableInvoice
     */
    public function read(Company $company, string $content): SupplierInvoice
    {
        return $this->reader->read($content) ?? $this->pdfReader->read($company, $content);
    }

    /**
     * @param SupplierInvoice|null $invoice what {@see read()} gave for this content, when it was already called
     *
     * @throws UnreadableInvoice
     */
    public function import(Company $company, string $content, ?SupplierInvoice $invoice = null): ImportedBill
    {
        $invoice ??= $this->read($company, $content);

        if (! $this->currencies->contains($invoice->currency)) {
            throw new UnreadableInvoice('currency');
        }

        $currency = new Currency($invoice->currency);

        $supplier = $this->suppliers->resolve($company, $invoice->sellerName, $invoice->sellerIdentifier);
        $this->supplierDetails->complete($supplier, $invoice->sellerIdentifier, $invoice->sellerVatNumber, $invoice->sellerAddress);

        $bill = new Bill();
        $bill->setCompany($company)
            ->setSupplier($supplier)
            ->setStatus(BillStatus::Draft)
            ->setBillNumber($invoice->number)
            ->setIssueDate($invoice->issueDate)
            ->setDueDate($invoice->dueDate)
            ->setCurrencyCode($invoice->currency)
            ->setTotalAmount($this->minor($invoice->total, $currency));

        if ($invoice->isCreditNote()) {
            $bill->setKind(BillKind::CreditNote);
        }

        $recorded = $this->bills->findTwin($bill);

        if ($recorded instanceof Bill) {
            if (! $recorded->hasDocument()) {
                $this->keepFile($recorded, $company, $content);
            }

            $this->entityManager->flush();

            return new ImportedBill($recorded, alreadyRecorded: true);
        }

        // A credit note: tied to the purchase it corrects, set against it once
        // the draft is confirmed (ApplyCreditNoteOnConfirmListener).
        if ($bill->isCreditNote()) {
            $credited = null !== $invoice->precedingNumber
                ? $this->bills->findOneBy(['supplier' => $supplier, 'billNumber' => $invoice->precedingNumber, 'kind' => BillKind::Invoice])
                : null;
            $bill->setCreditedBill($credited instanceof Bill ? $credited : null);
        }

        // Kept in franchise en base too, though nothing is deducted: whether
        // the supplier charged VAT is what tells a purchase from abroad that
        // owes it (CGI art. 283-2) from one that already bears it.
        if (null !== $invoice->tax) {
            $bill->setTaxAmount($this->minor($invoice->tax, $currency));
        }

        $this->keepFile($bill, $company, $content);

        $this->entityManager->persist($bill);
        $this->entityManager->flush();

        return new ImportedBill($bill);
    }

    private function keepFile(Bill $bill, Company $company, string $content): void
    {
        $stored = str_starts_with($content, '%PDF')
            ? $this->storage->storeContent($content, 'application/pdf', 'pdf', 'invoice.pdf', $company)
            : $this->storage->storeContent($content, 'application/xml', 'xml', 'invoice.xml', $company);
        $bill->setDocumentPath($stored->storagePath)->setDocumentMimeType($stored->mimeType);
    }

    private function minor(BigDecimal $amount, Currency $currency): BigInteger
    {
        return $this->scale->toMinorUnit($amount, $currency)->toScale(0, RoundingMode::HalfEven)->toBigInteger();
    }
}
