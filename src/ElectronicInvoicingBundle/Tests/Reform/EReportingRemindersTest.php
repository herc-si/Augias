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

namespace Augias\ElectronicInvoicingBundle\Tests\Reform;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Enum\ReportedSales;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicInvoiceProviderRegistry;
use Augias\ElectronicInvoicingBundle\Reform\EReportingReminder;
use Augias\ElectronicInvoicingBundle\Reform\EReportingReminders;
use Augias\ElectronicInvoicingBundle\Reform\ReformCalendar;
use Augias\ElectronicInvoicingBundle\Reform\SalesReporting;
use Augias\ElectronicInvoicingBundle\Repository\ReformDateRepository;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use function count;

#[CoversClass(EReportingReminders::class)]
final class EReportingRemindersTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    protected function setUp(): void
    {
        parent::setUp();

        // Off unless the test switches it on: a new company has them on since 09/12/2026.
        foreach ([SystemConfig::EREPORTING_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH] as $path) {
            self::getContainer()->get(SystemConfig::class)->set($path, null);
        }
    }

    public function testRemindsThreeMonthsAheadThenAlertsFromTheDate(): void
    {
        $this->french();
        $this->sale(private: true);

        self::assertNull($this->reminder('2027-05-31'));

        $soon = $this->reminder('2027-06-01');
        self::assertInstanceOf(EReportingReminder::class, $soon);
        self::assertFalse($soon->overdue);

        $overdue = $this->reminder('2027-09-01');
        self::assertInstanceOf(EReportingReminder::class, $overdue);
        self::assertTrue($overdue->overdue);
        self::assertFalse($overdue->needsPlatform);
        self::assertSame('2027-09-01', $overdue->requiredOn->format('Y-m-d'));
    }

    public function testSwitchedOnWithoutAPlatformStillAlerts(): void
    {
        $this->french();
        $this->sale(private: true);
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::EREPORTING_SINCE_CONFIG_PATH, '2027-01-01');

        self::assertTrue($this->reminder('2027-09-01')?->needsPlatform);

        $setting = new ElectronicInvoiceProviderSetting();
        $setting->setCompany($this->company)->setName('SUPER PDP')->setProvider('super_pdp')->setSettings([])->setActive(true);
        $this->save($setting);

        self::assertNull($this->reminder('2027-09-01'), 'Reported: nothing left to say.');
    }

    public function testACompanyThatSellsToBusinessesOnlyIsLeftAlone(): void
    {
        $this->french();
        $this->sale(private: false);
        $this->sale(private: true, status: InvoiceStatus::Draft);

        self::assertNull($this->reminder('2027-09-01'));
    }

    /** Each kind of sales has its own switch: one does not answer for the other. */
    public function testSalesAbroadHaveTheirOwnReminder(): void
    {
        $this->french();
        $this->sale(private: false, country: 'BE');
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::EREPORTING_SINCE_CONFIG_PATH, '2027-01-01');

        self::assertSame(ReportedSales::BusinessesAbroad, $this->reminder('2027-09-01')?->sales);
    }

    /** A purchase entered by hand from a supplier abroad; a draft is not one yet. */
    public function testPurchasesAbroadHaveTheirOwnReminder(): void
    {
        $this->french();
        $supplier = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'isCompany' => true]);
        $supplier->addAddress(new Address()->setStreet1('Main Street 1')->setCountry('DE')->setCompany($this->company));
        $bill = new Bill();
        $bill->setCompany($this->company);
        $bill->setSupplier($supplier)->setBillNumber('DE-1')->setStatus(BillStatus::Draft)->setTotalAmount(BigInteger::of(1000))->setCurrencyCode('EUR');
        $this->save($bill);

        self::assertNull($this->reminder('2027-09-01'));

        $bill->setStatus(BillStatus::Pending);
        $this->save($bill);

        self::assertSame(ReportedSales::PurchasesAbroad, $this->reminder('2027-09-01')?->sales);
    }

    public function testACompanyOutsideFranceIsLeftAlone(): void
    {
        $this->sale(private: true);

        self::assertNull($this->reminder('2027-09-01'));
    }

    /** Exempt care is outside the reform; what is bought abroad is not. */
    public function testCareIsNotReported(): void
    {
        $this->french();
        $this->sale(private: true);
        $config = self::getContainer()->get(SystemConfig::class);
        $reporting = self::getContainer()->get(SalesReporting::class);
        $config->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');
        self::assertNotNull($this->reminder('2027-09-01'), 'In franchise, sales to private individuals are reported.');

        $config->set(SystemConfig::VAT_EXEMPT_GROUND_CONFIG_PATH, 'care');
        self::assertNull($this->reminder('2027-09-01'));

        foreach (ReportedSales::cases() as $sales) {
            $config->set($sales->settingPath(), '2027-01-01');
            self::assertSame(ReportedSales::PurchasesAbroad === $sales, null !== $reporting->switchedOnSince($sales), $sales->name);
        }

        // Charging VAT again, the ground left behind no longer counts.
        $config->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '0');
        self::assertNotNull($reporting->switchedOnSince(ReportedSales::PrivateIndividuals));
    }

    private function reminder(string $now): ?EReportingReminder
    {
        $container = self::getContainer();
        $clock = new MockClock($now);
        $entityManager = $container->get('doctrine.orm.entity_manager');

        $reminders = new EReportingReminders(
            new ReformCalendar($container->get(ReformDateRepository::class), $entityManager, $clock),
            $container->get(SalesReporting::class),
            $container->get(ElectronicInvoiceProviderRegistry::class),
            $container->get(TaxIdentifierRepository::class),
            $container->get(CompanySelector::class),
            $entityManager,
            $clock,
            $container->get(ForeignSaleBuilder::class),
        )->current();

        self::assertLessThanOrEqual(1, count($reminders));

        return $reminders[0] ?? null;
    }

    private function french(): void
    {
        $siren = new TaxIdentifier()->setLabel(TaxIdentifierType::SIREN)->setValue('732829320');
        $siren->setCompany($this->company);
        $this->save($siren);
    }

    private function sale(bool $private, InvoiceStatus $status = InvoiceStatus::Pending, string $country = 'FR'): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'isCompany' => ! $private]);
        $client->addAddress(new Address()->setStreet1('Rue 1')->setCountry($country)->setCompany($this->company));

        $invoice = new Invoice();
        $invoice->setCompany($this->company);
        $invoice->setClient($client);
        $invoice->setInvoiceId($private ? 'B2C-' . $status->value : 'B2B');
        $invoice->setStatus($status);
        $invoice->setInvoiceDate(new DateTimeImmutable('today'));
        $invoice->addLine(new Line()->setDescription('Pizza')->setPrice(1200)->setQty(1)->updateTotal());
        $this->save($invoice);
    }

    private function save(object $entity): void
    {
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($entity);
        $entityManager->flush();
    }
}
