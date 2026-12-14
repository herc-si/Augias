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
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\AccountingBundle\Enum\PeriodType;
use Augias\AccountingBundle\Model\LedgerTaxSplit;
use Augias\AccountingBundle\Regime\Fr\MicroEntrepriseRegime;
use Augias\AccountingBundle\Repository\LedgerEntryRepository;
use Augias\AccountingBundle\Service\LedgerFeeder;
use Augias\AccountingBundle\Service\LedgerTaxSplitter;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteLine;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\AllocationKind;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\CreditReason;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Service\CreditNoteAllocator;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Enum\TaxCategory;
use Augias\TaxBundle\Enum\TaxType;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use function array_filter;
use function array_map;
use function array_values;
use function uniqid;

/**
 * Goods sold on an invoice are counted as sales of goods, whatever the
 * company mainly does.
 *
 * An IT consultant in micro-BNC who resells hardware, a craftsman who
 * supplies what he fits: the Urssaf expects those sales on their own line,
 * against their own ceiling (13/12/2026). The lines say which is goods; a
 * payment is split between the two in proportion.
 *
 * The invoice used throughout: 1 000 € of work and a 500 € liner, in
 * franchise en base unless a test says otherwise.
 */
#[CoversClass(LedgerFeeder::class)]
#[CoversClass(LedgerTaxSplitter::class)]
#[CoversClass(LedgerTaxSplit::class)]
#[Group('functional')]
final class GoodsRevenueLedgerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private EntityManagerInterface $entityManager;

    private Client $client;

    private SystemConfig $config;

    protected function setUp(): void
    {
        parent::setUp();

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;

        $config = self::getContainer()->get(SystemConfig::class);
        self::assertInstanceOf(SystemConfig::class, $config);
        $this->config = $config;
        $config->set(SystemConfig::CURRENCY_CONFIG_PATH, 'EUR');
        $config->set(AccountingSettings::REGIME, MicroEntrepriseRegime::CODE);
        $config->set(AccountingSettings::PRIMARY_ACTIVITY, ActivityNature::ServicesBnc->value);
        $config->set(AccountingSettings::DECLARATION_PERIODICITY, PeriodType::Quarter->value);
        $config->set(AccountingSettings::VAT_EXEMPT, '1');

        $this->client = ClientFactory::createOne(['name' => 'Piscines du Lac', 'currencyCode' => 'EUR']);
    }

    public function testTheGoodsOfAPaymentAreBookedAsSalesOfGoods(): void
    {
        $this->pay($this->invoice([$this->work(), $this->liner()]), 150_000);

        self::assertSame([
            ['invoice_payment', 'services_bnc', '100000'],
            ['payment_goods', 'sale_of_goods', '50000'],
        ], $this->summary());
    }

    /**
     * Half the invoice paid is half of each thing on it, as with the tax and
     * the disbursements.
     */
    public function testAPartialPaymentSplitsInProportion(): void
    {
        $this->pay($this->invoice([$this->work(), $this->liner()]), 75_000);

        self::assertSame([
            ['invoice_payment', 'services_bnc', '50000'],
            ['payment_goods', 'sale_of_goods', '25000'],
        ], $this->summary());
    }

    public function testAnInvoiceOfGoodsAloneIsOneSaleOfGoods(): void
    {
        $this->pay($this->invoice([$this->liner()]), 50_000);

        self::assertSame([['invoice_payment', 'sale_of_goods', '50000']], $this->summary());
    }

    public function testAnInvoiceWithoutGoodsIsBookedAsBefore(): void
    {
        $this->pay($this->invoice([$this->work()]), 100_000);

        self::assertSame([['invoice_payment', 'services_bnc', '100000']], $this->summary());
    }

    /**
     * A shop's services are not told apart: what it mainly does already is
     * the sale of goods.
     */
    public function testAShopKeepsEverythingUnderTheSaleOfGoods(): void
    {
        $this->config->set(AccountingSettings::PRIMARY_ACTIVITY, ActivityNature::SaleOfGoods->value);

        $this->pay($this->invoice([$this->work(), $this->liner()]), 150_000);

        self::assertSame([['invoice_payment', 'sale_of_goods', '150000']], $this->summary());
    }

    /**
     * Charging VAT, each entry carries the tax on what it records: the
     * return and the turnover read the same split.
     */
    public function testEachEntryCarriesTheTaxOnWhatItRecords(): void
    {
        $this->config->set(AccountingSettings::VAT_EXEMPT, '0');

        $this->pay($this->invoice([$this->work()->addTax($this->vat()), $this->liner()->addTax($this->vat())]), 180_000);

        $payment = $this->entryFrom(LedgerEntrySource::InvoicePayment);
        $goods = $this->entryFrom(LedgerEntrySource::PaymentGoods);

        self::assertSame(['120000', '100000', '20000'], [(string) $payment->getAmount(), (string) $payment->getNetAmount(), (string) $payment->getTaxAmount()]);
        self::assertSame(['60000', '50000', '10000'], [(string) $goods->getAmount(), (string) $goods->getNetAmount(), (string) $goods->getTaxAmount()]);
        self::assertSame(ActivityNature::SaleOfGoods, $goods->getActivityNature());
    }

    public function testAReversedPaymentTakesBothPartsBack(): void
    {
        $payment = $this->pay($this->invoice([$this->work(), $this->liner()]), 150_000);

        $payment = $this->entityManager->find(Payment::class, $payment->getId());
        self::assertInstanceOf(Payment::class, $payment);
        $payment->setStatus(PaymentStatus::Refunded);
        $this->entityManager->flush();

        self::assertSame([
            ['invoice_payment', 'services_bnc', '100000'],
            ['payment_goods', 'sale_of_goods', '50000'],
            ['invoice_refund', 'services_bnc', '-100000'],
            ['refund_goods', 'sale_of_goods', '-50000'],
        ], $this->summary());
        self::assertSame(
            $this->entryFrom(LedgerEntrySource::PaymentGoods)->getId()?->toRfc4122(),
            $this->entryFrom(LedgerEntrySource::RefundGoods)->getReverses()?->getId()?->toRfc4122(),
        );
    }

    /**
     * A liner given back comes off the sale of goods, read off the credit
     * note's own lines.
     */
    public function testARefundedCreditNoteGivesTheGoodsBackApart(): void
    {
        $creditNote = new CreditNote();
        $creditNote->setClient($this->entityManager->find(Client::class, $this->client->getId()));
        $creditNote->setCreditNoteId('AV-' . uniqid());
        $creditNote->setReason(CreditReason::Cancellation);
        $creditNote->setCreditNoteDate(new DateTimeImmutable('2026-05-02'));
        $creditNote->setStatus(CreditNoteStatus::Issued);
        $creditNote->setCompany($this->entityManager->find(Company::class, $this->company->getId()));
        $creditNote->addLine(new CreditNoteLine()->setDescription('Pose')->setPrice(100_000)->setQty(1));
        $creditNote->addLine(new CreditNoteLine()->setDescription('Liner')->setPrice(50_000)->setQty(1)->setSupplyType(SupplyType::Goods));

        $this->entityManager->persist($creditNote);
        $this->entityManager->flush();

        self::getContainer()->get(CreditNoteAllocator::class)
            ->allocate($creditNote, AllocationKind::Refund, 150_000);

        self::assertSame([
            ['invoice_refund', 'services_bnc', '-100000'],
            ['refund_goods', 'sale_of_goods', '-50000'],
        ], $this->summary());
    }

    private function work(): Line
    {
        return new Line()->setDescription('Pose du liner')->setPrice(100_000)->setQty(1);
    }

    private function liner(): Line
    {
        return new Line()->setDescription('Liner 75/100e')->setPrice(50_000)->setQty(1)->setSupplyType(SupplyType::Goods);
    }

    /**
     * @param list<Line> $lines
     */
    private function invoice(array $lines): Invoice
    {
        $invoice = new Invoice();
        $invoice->setClient($this->entityManager->find(Client::class, $this->client->getId()));
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setInvoiceId('INV-' . uniqid());
        $invoice->setInvoiceDate(new DateTimeImmutable('2026-01-05'));

        foreach ($lines as $line) {
            $invoice->addLine($line);
        }

        $this->entityManager->persist($invoice);
        $this->entityManager->flush();

        return $invoice;
    }

    private function pay(Invoice $invoice, int $amount): Payment
    {
        $payment = new Payment();
        $payment->setTotalAmount($amount);
        $payment->setCurrencyCode('EUR');
        $invoice->addPayment($payment);
        $payment->setClient($invoice->getClient());
        $payment->setStatus(PaymentStatus::Captured);
        $payment->setCompleted(new DateTimeImmutable('2026-02-10'));
        $payment->setCompany($this->entityManager->find(Company::class, $this->company->getId()));

        $this->entityManager->persist($payment);
        $this->entityManager->flush();

        return $payment;
    }

    private function vat(): LineTax
    {
        return new LineTax()
            ->setNameSnapshot('VAT')
            ->setRateSnapshot('20')
            ->setTypeSnapshot(TaxType::Exclusive)
            ->setCategorySnapshot(TaxCategory::Standard);
    }

    /**
     * The revenue book in short: source, nature, amount.
     *
     * @return list<array{string, string, string}>
     */
    private function summary(): array
    {
        return array_map(
            static fn (LedgerEntry $entry): array => [$entry->getSource()->value, (string) $entry->getActivityNature()?->value, (string) $entry->getAmount()],
            array_values(array_filter($this->entries(), static fn (LedgerEntry $entry): bool => 'revenue' === $entry->getBook()->value)),
        );
    }

    private function entryFrom(LedgerEntrySource $source): LedgerEntry
    {
        foreach ($this->entries() as $entry) {
            if ($source === $entry->getSource()) {
                return $entry;
            }
        }

        self::fail('No entry from ' . $source->value . ' was written.');
    }

    /**
     * @return list<LedgerEntry>
     */
    private function entries(): array
    {
        $this->entityManager->clear();

        return self::getContainer()->get(LedgerEntryRepository::class)->findBy([], ['entryDate' => 'ASC', 'created' => 'ASC']);
    }
}
