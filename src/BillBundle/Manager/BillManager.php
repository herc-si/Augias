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

namespace Augias\BillBundle\Manager;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Import\SupplierDetails;
use Augias\BillBundle\Repository\BillRepository;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Converts an imported {@see ElectronicInvoiceReceipt} into a tracked
 * {@see Bill}: a purchase to pay, or a supplier's credit note, set against
 * the purchase it corrects when that is here ({@see BillCreditManager}).
 *
 * @see \Augias\BillBundle\Tests\Manager\BillManagerTest
 */
final readonly class BillManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SupplierResolver $suppliers,
        private SystemConfig $systemConfig,
        private ?BillRepository $bills = null,
        private ?BillCreditManager $credits = null,
        private ?SupplierDetails $supplierDetails = null,
    ) {
    }

    public function createFromReceipt(ElectronicInvoiceReceipt $receipt): Bill
    {
        $supplier = $this->suppliers->resolve($receipt->getCompany(), $receipt->getSellerName(), $receipt->getSellerIdentifier());
        $this->supplierDetails?->complete($supplier, $receipt->getSellerIdentifier());

        // Already written down without its e-invoice — HERC SI's subscription,
        // recorded paid by card when Stripe took the money: the e-invoice is
        // attached to it rather than becoming a second purchase.
        $kind = $receipt->isCreditNote() ? BillKind::CreditNote : BillKind::Invoice;
        $existing = null !== $receipt->getInvoiceNumber()
            ? $this->bills?->findOneBy(['supplier' => $supplier, 'billNumber' => $receipt->getInvoiceNumber(), 'kind' => $kind, 'electronicInvoiceReceipt' => null])
            : null;

        if ($existing instanceof Bill) {
            $existing->setElectronicInvoiceReceipt($receipt);
            $this->entityManager->flush();

            return $existing;
        }

        $bill = new Bill();
        $bill->setCompany($receipt->getCompany())
            ->setKind($kind)
            ->setSupplier($supplier)
            ->setBillNumber($receipt->getInvoiceNumber())
            ->setStatus(BillStatus::Pending)
            ->setIssueDate($receipt->getIssueDate())
            ->setTotalAmount($receipt->getTotalAmount() ?? BigInteger::zero())
            ->setCurrencyCode($receipt->getCurrencyCode() ?? 'EUR')
            ->setElectronicInvoiceReceipt($receipt)
            // When its VAT is deductible, read off the invoice rather than
            // typed again: goods or services, and whether the supplier opted
            // for debits.
            ->setSupplyType($receipt->getSupplyType() ?? SupplyType::Services)
            ->setSupplierVatOnDebits($receipt->isSupplierVatOnDebits());

        // Received the day the platform handed it over, not the day it is filed.
        $fetched = $receipt->getCreated();
        if ($fetched instanceof DateTimeInterface) {
            $bill->setReceivedDate(new DateTimeImmutable($fetched->format('Y-m-d')));
        }

        // Only for a company that deducts VAT at all — one in franchise en
        // base has no use for it, and is not asked for it on the form either.
        if (! $this->systemConfig->isVatExempt($receipt->getCompany())) {
            $bill->setTaxAmount($receipt->getTaxAmount());
        }

        $this->entityManager->persist($bill);
        $this->entityManager->flush();

        // A credit note is set against the purchase it names; a purchase
        // takes the credit notes that came before it.
        if ($bill->isCreditNote()) {
            $bill->setCreditedBill($this->credits?->creditedBillFor($bill));
            $this->credits?->applyToCreditedBill($bill);
            $this->entityManager->flush();
        } else {
            $this->credits?->applyWaitingCreditNotes($bill);
        }

        return $bill;
    }
}
