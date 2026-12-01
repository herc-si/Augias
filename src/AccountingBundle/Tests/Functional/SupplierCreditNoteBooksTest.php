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

namespace Augias\AccountingBundle\Tests\Functional;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\ActivityNature;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\AccountingBundle\Enum\PeriodType;
use Augias\AccountingBundle\Model\DeclarationResult;
use Augias\AccountingBundle\Regime\Fr\ReelNormalRegime;
use Augias\AccountingBundle\Repository\LedgerEntryRepository;
use Augias\AccountingBundle\Service\AccountingPeriodManager;
use Augias\AccountingBundle\Service\LedgerFeeder;
use Augias\AccountingBundle\Service\VatReturnCalculator;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Manager\BillCreditManager;
use Augias\BillBundle\Manager\BillPaymentManager;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use function array_filter;
use function array_values;

/**
 * A supplier's credit note in the books: the deduction it takes back, and the
 * money that comes in when it is refunded. An offset writes nothing — the
 * purchase is paid less, and its smaller payment is the whole truth.
 */
#[CoversClass(LedgerFeeder::class)]
#[Group('functional')]
final class SupplierCreditNoteBooksTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private EntityManagerInterface $entityManager;

    private Client $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = self::getContainer()->get('doctrine.orm.entity_manager');

        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(SystemConfig::CURRENCY_CONFIG_PATH, 'EUR');
        $config->set(AccountingSettings::REGIME, ReelNormalRegime::CODE);
        $config->set(AccountingSettings::PRIMARY_ACTIVITY, ActivityNature::SaleOfGoods->value);
        $config->set(AccountingSettings::DECLARATION_PERIODICITY, PeriodType::Quarter->value);
        $config->set(AccountingSettings::VAT_EXEMPT, '0');

        $this->supplier = ClientFactory::createOne(['name' => 'Fournitures SARL', 'currencyCode' => 'EUR']);
    }

    /**
     * Goods: the purchase's VAT was deducted on its date; the credit note
     * takes its share back on its own date, and its refund does not take it
     * back a second time.
     */
    public function testACreditNoteOnGoodsTakesItsDeductionBackOnItsDate(): void
    {
        $purchase = $this->bill(BillKind::Invoice, SupplyType::Goods, 120_000, 20_000, '2026-03-20');
        $this->pay($purchase, 120_000, '2026-03-25');

        $creditNote = $this->bill(BillKind::CreditNote, SupplyType::Goods, 60_000, 10_000, '2026-04-15');

        $taken = $this->entriesFrom(LedgerBook::Bills, LedgerEntrySource::BillReceived, $creditNote);
        self::assertCount(1, $taken);
        self::assertSame('-10000', (string) $taken[0]->getTaxAmount());
        self::assertSame('2026-04-15', $taken[0]->getEntryDate()->format('Y-m-d'));

        $this->credits()->refund($this->reload($creditNote), BigInteger::of(60_000), new DateTimeImmutable('2026-05-02'));

        $refund = $this->entriesIn(LedgerBook::Purchase, LedgerEntrySource::BillRefund);
        self::assertCount(1, $refund);
        self::assertSame('-60000', (string) $refund[0]->getAmount());
        self::assertSame('-10000', (string) $refund[0]->getTaxAmount());

        self::assertSame('-20000', (string) $this->vatReturn('2026-02-01')->totalDue());
        self::assertSame('10000', (string) $this->vatReturn('2026-05-01')->totalDue(), 'Taken back once, not twice.');
    }

    /**
     * Services: deducted when paid, taken back when refunded.
     */
    public function testARefundOnServicesTakesTheDeductionBackWhenTheMoneyComesIn(): void
    {
        $purchase = $this->bill(BillKind::Invoice, SupplyType::Services, 120_000, 20_000, '2026-04-01');
        $this->pay($purchase, 120_000, '2026-04-05');

        $creditNote = $this->bill(BillKind::CreditNote, SupplyType::Services, 60_000, 10_000, '2026-04-15');
        self::assertCount(0, $this->entriesFrom(LedgerBook::Bills, LedgerEntrySource::BillReceived, $creditNote));

        $this->credits()->refund($this->reload($creditNote), BigInteger::of(60_000), new DateTimeImmutable('2026-05-02'));

        self::assertSame('-10000', (string) $this->vatReturn('2026-05-01')->totalDue());
    }

    /**
     * Set against a purchase still to pay: no entry of its own, the payment
     * of the rest is smaller.
     */
    public function testAnOffsetWritesNothingOfItsOwn(): void
    {
        $purchase = $this->bill(BillKind::Invoice, SupplyType::Services, 120_000, 20_000, '2026-04-01');
        $creditNote = $this->bill(BillKind::CreditNote, SupplyType::Services, 60_000, 10_000, '2026-04-15');

        $this->credits()->offset($this->reload($creditNote), $this->reload($purchase), BigInteger::of(60_000), new DateTimeImmutable('2026-04-15'));
        $this->pay($purchase, 60_000, '2026-04-20');

        self::assertCount(0, $this->entriesIn(LedgerBook::Purchase, LedgerEntrySource::BillRefund));
        self::assertSame('-10000', (string) $this->vatReturn('2026-05-01')->totalDue(), 'Half the purchase paid: half its VAT.');
    }

    private function bill(BillKind $kind, SupplyType $type, int $total, int $tax, string $date): Bill
    {
        $bill = new Bill()
            ->setKind($kind)
            ->setSupplier($this->entityManager->find(Client::class, $this->supplier->getId()))
            ->setTotalAmount(BigInteger::of($total))
            ->setTaxAmount(BigInteger::of($tax))
            ->setCurrencyCode('EUR')
            ->setIssueDate(new DateTimeImmutable($date))
            ->setStatus(BillStatus::Pending)
            ->setSupplyType($type)
            ->setCompany($this->entityManager->find(Company::class, $this->company->getId()));

        $this->entityManager->persist($bill);
        $this->entityManager->flush();

        return $bill;
    }

    private function pay(Bill $bill, int $amount, string $date): void
    {
        self::getContainer()->get(BillPaymentManager::class)->recordPayment($this->reload($bill), BigInteger::of($amount), new DateTimeImmutable($date), BillPaymentMethod::BankTransfer);
    }

    private function reload(Bill $bill): Bill
    {
        $bill = $this->entityManager->find(Bill::class, $bill->getId());
        self::assertInstanceOf(Bill::class, $bill);

        return $bill;
    }

    private function credits(): BillCreditManager
    {
        return self::getContainer()->get(BillCreditManager::class);
    }

    private function vatReturn(string $date): DeclarationResult
    {
        $period = self::getContainer()->get(AccountingPeriodManager::class)
            ->periodFor($this->entityManager->find(Company::class, $this->company->getId()), PeriodType::Quarter, new DateTimeImmutable($date));
        $this->entityManager->flush();

        return self::getContainer()->get(VatReturnCalculator::class)->calculate($period, 'EUR');
    }

    /**
     * @return list<LedgerEntry>
     */
    private function entriesIn(LedgerBook $book, LedgerEntrySource $source): array
    {
        $this->entityManager->clear();

        return self::getContainer()->get(LedgerEntryRepository::class)->findBy(['book' => $book, 'source' => $source]);
    }

    /**
     * @return list<LedgerEntry>
     */
    private function entriesFrom(LedgerBook $book, LedgerEntrySource $source, Bill $bill): array
    {
        return array_values(array_filter($this->entriesIn($book, $source), static fn (LedgerEntry $entry): bool => $entry->getSourceId()?->equals($bill->getId()) === true));
    }
}
