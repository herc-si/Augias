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

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\AccountingBundle\Repository\LedgerEntryRepository;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Storage\BillDocuments;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Deletes a purchase nothing came of yet: a duplicate, a wrong import.
 *
 * Being a draft is not enough. A confirmed purchase can go back to draft, and
 * its VAT may be in the books by then: deleting it would leave a deduction
 * without a purchase. One received electronically is refused to the supplier
 * instead. Those are cancelled, not deleted.
 *
 * @see \Augias\BillBundle\Tests\Functional\BillDeletionTest
 */
final readonly class BillDeletion
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LedgerEntryRepository $ledger,
        private BillDocuments $documents,
    ) {
    }

    public function isPossible(Bill $bill): bool
    {
        return BillStatus::Draft === $bill->getStatus()
            && null === $bill->getElectronicInvoiceReceipt()
            && $bill->getPayments()->isEmpty()
            && $bill->getCreditUses()->isEmpty()
            && $bill->getCreditOffsets()->isEmpty()
            && ! $this->isInTheBooks($bill);
    }

    /**
     * @return bool false when the purchase has to be kept
     */
    public function delete(Bill $bill): bool
    {
        if (! $this->isPossible($bill)) {
            return false;
        }

        $this->entityManager->remove($bill);
        $this->entityManager->flush();
        // Only once the purchase is gone.
        $this->documents->discard($bill->getDocumentPath());

        return true;
    }

    private function isInTheBooks(Bill $bill): bool
    {
        $id = $bill->getId();

        return $id instanceof Ulid
            && $this->ledger->findBySource($bill->getCompany(), LedgerBook::Bills, LedgerEntrySource::BillReceived, $id) instanceof LedgerEntry;
    }
}
