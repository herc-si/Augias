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

namespace Augias\ElectronicInvoicingBundle\Tests\Manager;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicReport;
use Augias\ElectronicInvoicingBundle\Enum\ReportKind;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicReportManager;
use Augias\ElectronicInvoicingBundle\Manager\ForeignPurchaseBuilder;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleException;
use Augias\ElectronicInvoicingBundle\Provider\ReportedPurchase;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpClient;
use Augias\ElectronicInvoicingBundle\Twig\EReportingExtension;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use function json_decode;
use function json_encode;
use function str_contains;

#[CoversClass(ForeignPurchaseBuilder::class)]
final class ForeignPurchaseBuilderTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    /** @var list<array<string, mixed>> what the platform holds */
    private array $stored = [];

    private int $suppliers = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->own(TaxIdentifierType::SIRET, '732 829 320 00074');
        $this->own(TaxIdentifierType::VAT_NUMBER, 'FR44732829320');
        // Off unless the test switches it on: a new company has them on since 09/12/2026.
        foreach ([SystemConfig::EREPORTING_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH] as $path) {
            self::getContainer()->get(SystemConfig::class)->set($path, null);
        }
    }

    /**
     * BOI-TVA-DECLA-20-30-50-10 § 60: goods from the Union and services are
     * declared, imports are not; a supplier in France or with a SIREN is not
     * abroad.
     */
    #[DataProvider('purchases')]
    public function testWhatIsDeclared(?string $expectedCategory, string $country, SupplyType $type, ?string $siren = null): void
    {
        $bill = $this->bill($this->supplier($country, 'BE0123456749', $siren), $type);
        $builder = self::getContainer()->get(ForeignPurchaseBuilder::class);

        if (null === $expectedCategory) {
            self::assertTrue(! $builder->concerns($bill) || ! $builder->purchase($bill) instanceof ReportedPurchase);

            return;
        }

        self::assertTrue($builder->concerns($bill));
        self::assertSame($expectedCategory, $builder->purchase($bill)?->subtotals[0]['category']);
    }

    /**
     * @return iterable<string, array{0: ?string, 1: string, 2: SupplyType, 3?: string}>
     */
    public static function purchases(): iterable
    {
        yield 'services from the Union' => ['AE', 'BE', SupplyType::Services];
        yield 'goods from the Union' => ['K', 'DE', SupplyType::Goods];
        yield 'services from outside the Union' => ['AE', 'US', SupplyType::Services];
        yield 'goods from outside the Union: an import' => [null, 'US', SupplyType::Goods];
        yield 'a supplier in France' => [null, 'FR', SupplyType::Services];
        yield 'a supplier with a SIREN' => [null, 'BE', SupplyType::Services, '732829320'];
    }

    public function testTheSupplierIsTheSellerAndTheCompanyTheBuyer(): void
    {
        $purchase = $this->purchase($this->bill($this->supplier('US'), SupplyType::Services, 120000));

        self::assertSame(['US', 'USACME SUPPLIES 1', '0227', null], [$purchase->sellerCountry, $purchase->sellerId, $purchase->sellerIdScheme, $purchase->sellerVatNumber]);
        self::assertSame(['732829320', 'FR44732829320'], [$purchase->buyerSiren, $purchase->buyerVatNumber]);
        self::assertSame(['380', 'SUP-1', '1200.00', '0.00'], [$purchase->type, $purchase->number, $purchase->taxExclusiveAmount, $purchase->taxTotal]);
    }

    /** French VAT charged by a supplier registered in France: the rate its amounts come to. */
    public function testFrenchVatChargedIsDeclaredAtItsRate(): void
    {
        $purchase = $this->purchase($this->bill($this->supplier('BE', 'BE0123456749'), SupplyType::Services, 120000, 20000));

        self::assertSame([['category' => 'S', 'rate' => '20.00', 'taxable' => '1000.00', 'tax' => '200.00']], $purchase->subtotals);
    }

    public function testVatMatchingNoFrenchRateIsRefused(): void
    {
        $this->expectExceptionObject(new ForeignSaleException('einvoicing.ereporting.purchases_abroad.rate_unknown'));

        $this->purchase($this->bill($this->supplier('BE', 'BE0123456749'), SupplyType::Services, 117000, 17000));
    }

    public function testACreditNoteNamesThePurchaseItCorrects(): void
    {
        $supplier = $this->supplier('BE', 'BE0123456749');
        $purchase = $this->bill($supplier, SupplyType::Services, 100000, null, 'SUP-1');
        $credit = $this->bill($supplier, SupplyType::Services, 20000, null, 'SUP-AV-1');
        $credit->setKind(BillKind::CreditNote)->setCreditedBill($purchase);
        $this->save($credit);

        $reported = $this->purchase($credit);

        self::assertSame(['381', 'SUP-1'], [$reported->type, $reported->creditedNumber]);
    }

    public function testNothingIsReportedUntilItsOwnSwitchIsOn(): void
    {
        $this->connect();
        $this->config(SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, '2020-01-01');
        $this->bill($this->supplier('US'), SupplyType::Services);
        $this->bill($this->supplier('US'), SupplyType::Services, 50000, null, 'SUP-DRAFT', BillStatus::Draft);

        self::assertSame(['reported' => 0, 'failed' => 0], $this->report());

        $this->config(SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH, '2020-01-01');

        self::assertSame(['reported' => 1, 'failed' => 0], $this->report(), 'The draft stays out.');
        self::assertSame(['reported' => 0, 'failed' => 0], $this->report(), 'Not twice.');
        self::assertSame('in', $this->stored[0]['direction']);
        self::assertSame('SUP-1', $this->stored[0]['number']);
        self::assertSame(['country' => 'FR', 'company_id' => '732829320', 'company_id_scheme_id' => '0002', 'tax_registration_id' => 'FR44732829320', 'tax_registration_id_qualifying_id' => 'VAT'], $this->stored[0]['buyer']);
        self::assertArrayNotHasKey('lines', $this->stored[0]);
        self::assertSame(ReportKind::Purchase, self::getContainer()->get('doctrine')->getRepository(ElectronicReport::class)->findOneBy([])?->getKind());
    }

    /**
     * The purchase's page says where its declaration stands, as an
     * invoice's does; nothing for an import.
     */
    public function testThePurchasePageSaysWhereItsDeclarationStands(): void
    {
        $this->connect();
        $extension = self::getContainer()->get(EReportingExtension::class);
        $bill = $this->bill($this->supplier('US'), SupplyType::Services);
        $import = $this->bill($this->supplier('US'), SupplyType::Goods, 50000, null, 'SUP-IMPORT');

        self::assertNull($extension->state($import));
        $state = $extension->state($bill);
        self::assertIsArray($state);
        self::assertFalse($state['switchedOn']);
        self::assertSame('einvoicing.ereporting.purchase.', $state['texts']);

        $this->config(SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH, '2020-01-01');
        $state = $extension->state($bill);
        self::assertIsArray($state);
        self::assertTrue($state['waiting']);
        self::assertNull($state['report']);

        $this->report();
        $state = $extension->state($bill);
        self::assertIsArray($state);
        self::assertInstanceOf(ElectronicReport::class, $state['report']);
        self::assertTrue($state['report']->isSuccess());
    }

    public function testAMissingSupplierVatNumberIsToldThenThePurchaseGoesOut(): void
    {
        $this->connect();
        $this->config(SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH, '2020-01-01');
        $supplier = $this->supplier('BE');
        $this->bill($supplier, SupplyType::Services);

        self::assertSame(['reported' => 0, 'failed' => 1], $this->report());
        $report = self::getContainer()->get('doctrine')->getRepository(ElectronicReport::class)->findOneBy([]);
        self::assertSame('einvoicing.ereporting.purchases_abroad.missing_supplier_vat_number', $report?->getMessage());

        $supplier->addTaxIdentifier(new TaxIdentifier()->setLabel(TaxIdentifierType::VAT_NUMBER)->setValue('BE0123456749')->setCompany($this->company));
        self::getContainer()->get('doctrine')->getManager()->flush();

        self::assertSame(['reported' => 1, 'failed' => 0], $this->report());
        self::assertSame(['country' => 'BE', 'company_id' => 'BE0123456749', 'company_id_scheme_id' => '0223', 'tax_registration_id' => 'BE0123456749', 'tax_registration_id_qualifying_id' => 'VAT'], $this->stored[0]['seller']);
    }

    private function purchase(Bill $bill): ReportedPurchase
    {
        $purchase = self::getContainer()->get(ForeignPurchaseBuilder::class)->purchase($bill);
        self::assertInstanceOf(ReportedPurchase::class, $purchase);

        return $purchase;
    }

    /**
     * @return array{reported: int, failed: int}
     */
    private function report(): array
    {
        return self::getContainer()->get(ElectronicReportManager::class)->reportPending($this->company);
    }

    private function config(string $path, ?string $value): void
    {
        self::getContainer()->get(SystemConfig::class)->set($path, $value);
    }

    private function own(string $label, string $value): void
    {
        $identifier = new TaxIdentifier()->setLabel($label)->setValue($value);
        $identifier->setCompany($this->company);
        $this->save($identifier);
    }

    private function supplier(string $country, ?string $vatNumber = null, ?string $siren = null): Client
    {
        $supplier = ClientFactory::createOne(['company' => $this->company, 'name' => 'Acme Supplies ' . ++$this->suppliers, 'currencyCode' => 'EUR', 'isCompany' => true]);
        self::assertInstanceOf(Client::class, $supplier);

        $address = new Address()->setStreet1('1 Main Street')->setCountry($country);
        $address->setCompany($this->company);
        $supplier->addAddress($address);

        foreach ([TaxIdentifierType::VAT_NUMBER => $vatNumber, TaxIdentifierType::SIREN => $siren] as $label => $value) {
            if (null !== $value) {
                $identifier = new TaxIdentifier()->setLabel($label)->setValue($value);
                $identifier->setCompany($this->company);
                $supplier->addTaxIdentifier($identifier);
            }
        }

        $this->save($supplier);

        return $supplier;
    }

    private function bill(Client $supplier, SupplyType $type, int $total = 100000, ?int $tax = null, string $number = 'SUP-1', BillStatus $status = BillStatus::Pending): Bill
    {
        $bill = new Bill();
        $bill->setCompany($this->company);
        $bill->setSupplier($supplier)
            ->setBillNumber($number)
            ->setStatus($status)
            ->setIssueDate(new DateTimeImmutable('today'))
            ->setTotalAmount(BigInteger::of($total))
            ->setTaxAmount(null === $tax ? null : BigInteger::of($tax))
            ->setSupplyType($type)
            ->setCurrencyCode('EUR');
        $this->save($bill);

        return $bill;
    }

    private function connect(): void
    {
        self::getContainer()->set(SuperPdpClient::class, new SuperPdpClient(new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            if (str_contains($url, '/oauth2/token')) {
                return new MockResponse((string) json_encode(['access_token' => 'a-token']));
            }

            if ('GET' === $method) {
                return new MockResponse((string) json_encode(['data' => $this->stored]));
            }

            $sent = json_decode((string) $options['body'], true)['data'][0] + ['id' => 41];
            $this->stored[] = $sent;

            return new MockResponse((string) json_encode(['data' => [$sent]]));
        })));

        $setting = new ElectronicInvoiceProviderSetting();
        $setting->setCompany($this->company)->setName('SUPER PDP')->setProvider('super_pdp')
            ->setSettings(['client_id' => 'id', 'client_secret' => 'secret'])->setActive(true);
        $this->save($setting);
    }

    private function save(object $entity): void
    {
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($entity);
        $entityManager->flush();
    }
}
