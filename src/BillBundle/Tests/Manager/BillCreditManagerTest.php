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

namespace Augias\BillBundle\Tests\Manager;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillCreditKind;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Manager\BillCreditManager;
use Augias\BillBundle\Manager\BillManager;
use Augias\BillBundle\Manager\BillPaymentManager;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A supplier's credit note received electronically, set against the purchase
 * it names — on the test instance (01/12/2026), FACT-10-2026, credited in
 * full, was still a purchase to pay on the buyer's side.
 */
#[CoversClass(BillCreditManager::class)]
final class BillCreditManagerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private int $reference = 0;

    public function testACreditNoteInFullSettlesThePurchaseItNames(): void
    {
        $purchase = $this->received('FACT-10', 10700);
        $creditNote = $this->received('AV-1', 10700, crediting: 'FACT-10');

        self::assertSame(BillKind::CreditNote, $creditNote->getKind());
        self::assertSame($purchase, $creditNote->getCreditedBill());
        self::assertSame(BillStatus::Credited, $purchase->getStatus());
        self::assertTrue($purchase->getBalance()->isZero());
        self::assertSame(BillStatus::Settled, $creditNote->getStatus());
    }

    public function testAPartCreditNoteLeavesTheRestToPay(): void
    {
        $purchase = $this->received('FACT-11', 10800);
        $creditNote = $this->received('AV-2', 3000, crediting: 'FACT-11');

        self::assertSame(BillStatus::Pending, $purchase->getStatus());
        self::assertSame('7800', $purchase->getBalance()->getAmount());
        self::assertSame(BillStatus::Settled, $creditNote->getStatus());

        // The rest paid: paid, not credited — money changed hands.
        self::getContainer()->get(BillPaymentManager::class)->recordPayment($purchase, BigInteger::of(7800), new DateTimeImmutable('today'), BillPaymentMethod::BankTransfer);
        self::assertSame(BillStatus::Paid, $purchase->getStatus());
    }

    public function testACreditNoteReceivedFirstWaitsForItsPurchase(): void
    {
        $creditNote = $this->received('AV-3', 10700, crediting: 'FACT-12');
        self::assertNull($creditNote->getCreditedBill());
        self::assertSame(BillStatus::Pending, $creditNote->getStatus());

        $purchase = $this->received('FACT-12', 10700);

        self::assertSame($purchase, $creditNote->getCreditedBill());
        self::assertSame(BillStatus::Credited, $purchase->getStatus());
        self::assertSame(BillStatus::Settled, $creditNote->getStatus());
    }

    /**
     * Already paid: the supplier owes the money back. The credit note stays
     * to use, and is settled once refunded.
     */
    public function testACreditNoteOnAPaidPurchaseIsToBeRefunded(): void
    {
        $purchase = $this->received('FACT-13', 10700);
        self::getContainer()->get(BillPaymentManager::class)->recordPayment($purchase, BigInteger::of(10700), new DateTimeImmutable('today'), BillPaymentMethod::BankTransfer);

        $creditNote = $this->received('AV-4', 10700, crediting: 'FACT-13');

        self::assertSame(BillStatus::Paid, $purchase->getStatus());
        self::assertSame(BillStatus::Pending, $creditNote->getStatus());
        self::assertSame('10700', $creditNote->getBalance()->getAmount());

        $refund = $this->credits()->refund($creditNote, BigInteger::of(10700), new DateTimeImmutable('today'));

        self::assertSame(BillCreditKind::Refund, $refund->getKind());
        self::assertSame(BillStatus::Settled, $creditNote->getStatus());
    }

    public function testNoMoreIsSetAgainstAPurchaseThanIsOwed(): void
    {
        $purchase = $this->received('FACT-14', 5000);
        $creditNote = $this->received('AV-5', 8000);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bill.credit.error.more_than_owed');

        $this->credits()->offset($creditNote, $purchase, BigInteger::of(6000), new DateTimeImmutable('today'));
    }

    /**
     * Bigger than what is owed: the purchase is settled, the rest stays the
     * supplier's credit.
     */
    public function testWhatIsLeftOfABiggerCreditNoteStaysToUse(): void
    {
        $purchase = $this->received('FACT-15', 5000);
        $creditNote = $this->received('AV-6', 8000, crediting: 'FACT-15');

        self::assertSame(BillStatus::Credited, $purchase->getStatus());
        self::assertSame(BillStatus::Pending, $creditNote->getStatus());
        self::assertSame('3000', $creditNote->getBalance()->getAmount());
    }

    private function received(string $number, int $total, ?string $crediting = null): Bill
    {
        $receipt = new ElectronicInvoiceReceipt()
            ->setCompany($this->company)
            ->setProvider('super_pdp')
            ->setExternalReference((string) ++$this->reference)
            ->setInvoiceNumber($number)
            ->setSellerName('Tricatel')
            ->setSellerIdentifier('000000001')
            ->setIssueDate(new DateTimeImmutable('today'))
            ->setTotalAmount(BigInteger::of($total))
            ->setCurrencyCode('EUR')
            ->setDocumentTypeCode(null === $crediting && ! str_starts_with($number, 'AV') ? 380 : 381)
            ->setPrecedingInvoiceNumber($crediting);

        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($receipt);
        $entityManager->flush();

        return self::getContainer()->get(BillManager::class)->createFromReceipt($receipt);
    }

    private function credits(): BillCreditManager
    {
        return self::getContainer()->get(BillCreditManager::class);
    }
}
