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
use Augias\BillBundle\Entity\BillCreditAllocation;
use Augias\BillBundle\Enum\BillCreditKind;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Model\Graph;
use Augias\BillBundle\Repository\BillRepository;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Component\Workflow\WorkflowInterface;
use function in_array;

/**
 * Uses a supplier's credit note: sets it against a purchase, records the
 * supplier paying it back, and closes either side once nothing is left — the
 * accounts-payable mirror of what credit notes do on the sales side.
 *
 * A credit note received electronically names the invoice it corrects
 * (BT-25): it is set against that purchase as soon as both are here, in
 * whichever order they came, so that a purchase the supplier took back is
 * not paid (test instance, 01/12/2026: FACT-10-2026, credited in full, was
 * still a purchase to pay on the buyer's side).
 *
 * @see \Augias\BillBundle\Tests\Manager\BillCreditManagerTest
 */
final readonly class BillCreditManager
{
    /** A purchase something can still be set against. */
    private const array OPEN = [BillStatus::Pending, BillStatus::Overdue];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkflowInterface $billStateMachine,
        private BillRepository $bills,
    ) {
    }

    /**
     * The purchase a credit note corrects, by the supplier and the invoice
     * number it names — null when it names none, or one not recorded here.
     */
    public function creditedBillFor(Bill $creditNote): ?Bill
    {
        $number = $creditNote->getElectronicInvoiceReceipt()?->getPrecedingInvoiceNumber();

        if (null === $number) {
            return null;
        }

        $credited = $this->bills->findOneBy(['supplier' => $creditNote->getSupplier(), 'billNumber' => $number, 'kind' => BillKind::Invoice]);

        return $credited instanceof Bill ? $credited : null;
    }

    /**
     * Sets a credit note against the purchase it corrects, for as much as is
     * owed on it — the rest stays the supplier's credit. Nothing when the
     * purchase is paid already: the supplier then owes the money back.
     */
    public function applyToCreditedBill(Bill $creditNote): ?BillCreditAllocation
    {
        $credited = $creditNote->getCreditedBill();

        if (! $creditNote->isCreditNote() || ! $credited instanceof Bill || ! $this->isOpen($credited)
            || $credited->getSupplier() !== $creditNote->getSupplier() || $credited->getCurrencyCode() !== $creditNote->getCurrencyCode()) {
            return null;
        }

        $amount = $this->smallest($creditNote->getBalance()->getAmount(), $credited->getBalance()->getAmount());

        if (! $amount->isPositive()) {
            return null;
        }

        return $this->offset($creditNote, $credited, $amount, $creditNote->getIssueDate() ?? new DateTimeImmutable('today'));
    }

    /**
     * A purchase that arrived after the credit notes correcting it: they are
     * linked and set against it now.
     */
    public function applyWaitingCreditNotes(Bill $bill): void
    {
        if ($bill->isCreditNote() || null === $bill->getBillNumber()) {
            return;
        }

        foreach ($this->bills->findBy(['supplier' => $bill->getSupplier(), 'kind' => BillKind::CreditNote, 'creditedBill' => null]) as $creditNote) {
            if ($creditNote->getElectronicInvoiceReceipt()?->getPrecedingInvoiceNumber() !== $bill->getBillNumber()) {
                continue;
            }

            $creditNote->setCreditedBill($bill);
            $this->applyToCreditedBill($creditNote);
        }

        $this->entityManager->flush();
    }

    /**
     * @throws InvalidArgumentException when the amount is more than is left on
     *                                  the credit note or owed on the purchase
     */
    public function offset(Bill $creditNote, Bill $bill, BigNumber $amount, DateTimeImmutable $on, ?string $notes = null): BillCreditAllocation
    {
        if (! $creditNote->isCreditNote() || $bill->isCreditNote()) {
            throw new InvalidArgumentException('bill.credit.error.not_a_credit_note');
        }

        if ($bill->getSupplier() !== $creditNote->getSupplier() || $bill->getCurrencyCode() !== $creditNote->getCurrencyCode()) {
            throw new InvalidArgumentException('bill.credit.error.other_supplier');
        }

        if (! $this->isOpen($bill)) {
            throw new InvalidArgumentException('bill.credit.error.purchase_closed');
        }

        $this->check($amount, $creditNote);

        if ($amount->isGreaterThan($bill->getBalance()->getAmount())) {
            throw new InvalidArgumentException('bill.credit.error.more_than_owed');
        }

        return $this->allocate($creditNote, BillCreditKind::Offset, $amount, $on, $notes, $bill);
    }

    /**
     * The supplier paid the credit note back.
     *
     * @throws InvalidArgumentException when the amount is more than is left
     */
    public function refund(Bill $creditNote, BigNumber $amount, DateTimeImmutable $on, ?string $notes = null): BillCreditAllocation
    {
        if (! $creditNote->isCreditNote()) {
            throw new InvalidArgumentException('bill.credit.error.not_a_credit_note');
        }

        $this->check($amount, $creditNote);

        return $this->allocate($creditNote, BillCreditKind::Refund, $amount, $on, $notes);
    }

    /**
     * Closes what nothing is left on: a credit note used up is settled; a
     * purchase nothing is owed on is credited when credit notes alone took it
     * back, paid otherwise.
     */
    public function refresh(Bill $bill): void
    {
        if (! $bill->getBalance()->isZero()) {
            return;
        }

        $transition = match (true) {
            $bill->isCreditNote() => Graph::TRANSITION_SETTLE,
            $bill->getPaidAmount()->isZero() => Graph::TRANSITION_CREDIT,
            default => Graph::TRANSITION_PAY,
        };

        if ($this->billStateMachine->can($bill, $transition)) {
            $this->billStateMachine->apply($bill, $transition);
        }
    }

    private function allocate(Bill $creditNote, BillCreditKind $kind, BigNumber $amount, DateTimeImmutable $on, ?string $notes, ?Bill $bill = null): BillCreditAllocation
    {
        $allocation = new BillCreditAllocation();
        $allocation->setCompany($creditNote->getCompany())
            ->setKind($kind)
            ->setAmount($amount->toBigInteger())
            ->setAllocatedOn($on)
            ->setNotes($notes)
            ->setBill($bill);

        $creditNote->addCreditUse($allocation);
        $this->entityManager->persist($allocation);

        $this->refresh($creditNote);

        if ($bill instanceof Bill) {
            $this->refresh($bill);
        }

        $this->entityManager->flush();

        return $allocation;
    }

    private function check(BigNumber $amount, Bill $creditNote): void
    {
        if (! $amount->isPositive()) {
            throw new InvalidArgumentException('bill.credit.error.amount');
        }

        if (! in_array($creditNote->getStatus(), self::OPEN, true)) {
            throw new InvalidArgumentException('bill.credit.error.credit_note_closed');
        }

        if ($amount->isGreaterThan($creditNote->getBalance()->getAmount())) {
            throw new InvalidArgumentException('bill.credit.error.more_than_left');
        }
    }

    private function isOpen(Bill $bill): bool
    {
        return in_array($bill->getStatus(), self::OPEN, true);
    }

    private function smallest(string $a, string $b): BigInteger
    {
        return BigInteger::min(BigInteger::of($a), BigInteger::of($b));
    }
}
