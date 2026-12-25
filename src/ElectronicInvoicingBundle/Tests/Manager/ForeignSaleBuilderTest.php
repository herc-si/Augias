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

use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicReport;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicReportManager;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleException;
use Augias\ElectronicInvoicingBundle\Provider\ReportedInvoice;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpClient;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteLine;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Enum\TaxCategory;
use Augias\TaxBundle\Enum\TaxType;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use function array_column;
use function json_decode;
use function json_encode;
use function str_contains;

final class ForeignSaleBuilderTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    /** @var list<array<string, mixed>> what the platform holds */
    private array $stored = [];

    /** @var list<array<string, mixed>> */
    private array $payments = [];

    private int $clients = 0;

    /** The platform stores what it is sent, but its answer is lost. */
    private bool $answerLost = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->config(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '0');
        $this->own(TaxIdentifierType::SIRET, '732 829 320 00074');
        $this->own(TaxIdentifierType::VAT_NUMBER, 'FR44732829320');
        // Off unless the test switches it on: a new company has them on since 09/12/2026.
        foreach ([SystemConfig::EREPORTING_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH] as $path) {
            self::getContainer()->get(SystemConfig::class)->set($path, null);
        }
    }

    #[DataProvider('clients')]
    public function testWhoIsABusinessAbroad(bool $expected, ?string $country, bool $company = true, ?string $siret = null): void
    {
        $client = $this->client($country, company: $company);

        if (null !== $siret) {
            $client->addTaxIdentifier(new TaxIdentifier()->setLabel(TaxIdentifierType::SIRET)->setValue($siret));
        }

        self::assertSame($expected, $this->builder()->isBusinessAbroad($client));
    }

    /**
     * @return iterable<string, array{0: bool, 1: ?string, 2?: bool, 3?: string}>
     */
    public static function clients(): iterable
    {
        yield 'Belgium' => [true, 'BE'];
        yield 'United States' => [true, 'US'];
        yield 'Monaco' => [true, 'MC'];
        yield 'French Guiana, outside French VAT' => [true, 'GF'];
        yield 'France' => [false, 'FR'];
        yield 'Réunion, inside French VAT' => [false, 'RE'];
        yield 'no address' => [false, null];
        yield 'a private individual' => [false, 'BE', false];
        yield 'invoiced electronically' => [false, 'BE', true, '55210055400013'];
    }

    #[DataProvider('untaxed')]
    public function testALineWithoutVatSaysWhy(string $code, ?string $reasonCode, string $country, SupplyType $type): void
    {
        $invoice = $this->reported($this->invoice($this->client($country, 'BE0123456749'), [[$type, 100000, null]]));

        self::assertSame([['category' => $code, 'rate' => '0.00', 'taxable' => '1000.00', 'tax' => '0.00', 'reasonCode' => $reasonCode]], self::withoutReason($invoice));
        self::assertSame(SupplyType::Goods === $type, $invoice->goodsOnly);
    }

    /**
     * @return iterable<string, array{string, ?string, string, SupplyType}>
     */
    public static function untaxed(): iterable
    {
        yield 'services inside the Union' => ['AE', 'VATEX-EU-AE', 'BE', SupplyType::Services];
        yield 'goods inside the Union' => ['K', 'VATEX-EU-IC', 'BE', SupplyType::Goods];
        yield 'services outside the Union' => ['O', 'VATEX-EU-O', 'US', SupplyType::Services];
        yield 'goods outside the Union' => ['G', 'VATEX-EU-G', 'US', SupplyType::Goods];
    }

    /**
     * An invoice to a German client left without the word the law asks for
     * (tester round, 25/12/2026).
     */
    #[TestWith(['BE', SupplyType::Services, 'Autoliquidation : TVA non applicable, article 259, 1° du CGI'])]
    #[TestWith(['US', SupplyType::Services, 'TVA non applicable, article 259, 1° du CGI'])]
    #[TestWith(['BE', SupplyType::Goods, 'Exonération de TVA, article 262 ter, I du CGI'])]
    #[TestWith(['US', SupplyType::Goods, 'Exonération de TVA, article 262, I du CGI'])]
    public function testTheDocumentPrintsWhyItChargesNoVat(string $country, SupplyType $type, string $mention): void
    {
        self::assertSame([$mention], $this->builder()->mentions($this->invoice($this->client($country, 'BE0123456749'), [[$type, 100000, null], [$type, 5000, null]])));
    }

    public function testNothingIsPrintedWhenVatIsChargedOrTheClientIsInFrance(): void
    {
        self::assertSame([], $this->builder()->mentions($this->invoice($this->client('BE'), [[SupplyType::Services, 100000, '20']])));
        self::assertSame([], $this->builder()->mentions($this->invoice($this->client('FR'), [[SupplyType::Services, 100000, null]], 'EXP-2')));
        self::assertSame([], $this->builder()->mentions($this->invoice($this->client('BE', company: false), [[SupplyType::Services, 100000, null]], 'EXP-3')));
    }

    public function testAReverseChargeRateIsNamedInFranceToo(): void
    {
        $invoice = $this->invoice($this->client('FR'), []);
        $invoice->addLine(new Line()->setDescription('Pose')->setPrice(100000)->setQty(1)->addTax(new LineTax()->setNameSnapshot('Sous-traitance')->setRateSnapshot('20')->setTypeSnapshot(TaxType::Exclusive)->setCategorySnapshot(TaxCategory::ReverseCharge)));

        self::assertSame(['Autoliquidation'], $this->builder()->mentions($invoice));

        $this->config(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');
        self::assertSame([], $this->builder()->mentions($invoice));
    }

    public function testTheBuyerIsNamedByItsVatNumberInsideTheUnionAndByNameOutside(): void
    {
        $belgian = $this->reported($this->invoice($this->client('BE', 'BE 0123.456.749'), [[SupplyType::Services, 100000, null]]));
        self::assertSame(['BE0123456749', '0223', 'BE0123456749'], [$belgian->buyerId, $belgian->buyerIdScheme, $belgian->buyerVatNumber]);
        self::assertSame(['732829320', 'FR44732829320'], [$belgian->sellerSiren, $belgian->sellerVatNumber]);

        $american = $this->reported($this->invoice($this->client('US'), [[SupplyType::Services, 100000, null]], 'EXP-2'));
        self::assertSame(['USACME CORPORATION', '0227', null], [$american->buyerId, $american->buyerIdScheme, $american->buyerVatNumber]);
    }

    public function testVatChargedIsBrokenDownByRate(): void
    {
        $invoice = $this->reported($this->invoice($this->client('US'), [[SupplyType::Services, 100000, '20'], [SupplyType::Services, 10000, null]]));

        self::assertSame(['1100.00', '200.00'], [$invoice->taxExclusiveAmount, $invoice->taxTotal]);
        self::assertSame(['S', 'O'], array_column($invoice->subtotals, 'category'));
        self::assertSame(['1000.000000', '100.000000'], array_column($invoice->lines, 'price'));
    }

    /** Rule G1.102: "E" needs a VAT number, "Z" is for a franchise without one. */
    public function testInFranchise(): void
    {
        $this->config(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');
        $invoice = $this->invoice($this->client('US'), [[SupplyType::Services, 100000, null]]);

        self::assertSame([['E', 'VATEX-FR-FRANCHISE']], [[$this->reported($invoice)->subtotals[0]['category'], $this->reported($invoice)->subtotals[0]['reasonCode']]]);

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->remove($entityManager->getRepository(TaxIdentifier::class)->findOneBy(['label' => TaxIdentifierType::VAT_NUMBER]));
        $entityManager->flush();

        self::assertSame('Z', $this->reported($invoice)->subtotals[0]['category']);
    }

    public function testVatInAnotherCurrencyIsRefused(): void
    {
        $client = $this->client('US', currency: 'USD');

        self::assertSame('USD', $this->reported($this->invoice($client, [[SupplyType::Services, 100000, null]]))->currency);

        $this->expectException(ForeignSaleException::class);
        $this->builder()->invoice($this->invoice($client, [[SupplyType::Services, 100000, '20']], 'EXP-2'));
    }

    public function testNothingIsReportedUntilItsOwnSwitchIsOn(): void
    {
        $this->connect();
        $this->config(SystemConfig::EREPORTING_SINCE_CONFIG_PATH, '2020-01-01');
        $this->invoice($this->client('US'), [[SupplyType::Services, 100000, null]]);

        self::assertSame(['reported' => 0, 'failed' => 0], $this->report());

        $this->config(SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, '2020-01-01');

        self::assertSame(['reported' => 1, 'failed' => 0], $this->report());
        self::assertSame(['reported' => 0, 'failed' => 0], $this->report(), 'Not twice.');
        self::assertSame('EXP-1', $this->stored[0]['number']);
        self::assertSame(['tax_exclusive_amount' => '1000.00', 'tax_amount' => '0.00', 'currency_code' => 'EUR'], $this->stored[0]['total']);
    }

    /** The platform takes duplicates, the administration refuses them. */
    public function testALostAnswerDoesNotReportTheInvoiceTwice(): void
    {
        $this->connect();
        $this->config(SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, '2020-01-01');
        $this->invoice($this->client('US'), [[SupplyType::Services, 100000, null]]);

        $this->answerLost = true;
        self::assertSame(['reported' => 0, 'failed' => 1], $this->report());

        $this->answerLost = false;
        self::assertSame(['reported' => 1, 'failed' => 0], $this->report());
        self::assertCount(1, $this->stored);
    }

    public function testAMissingVatNumberIsToldThenTheInvoiceGoesOut(): void
    {
        $this->connect();
        $this->config(SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, '2020-01-01');
        $client = $this->client('BE');
        $this->invoice($client, [[SupplyType::Services, 100000, null]]);

        self::assertSame(['reported' => 0, 'failed' => 1], $this->report());
        $report = self::getContainer()->get('doctrine')->getRepository(ElectronicReport::class)->findOneBy([]);
        self::assertSame('einvoicing.ereporting.abroad.missing_client_vat_number', $report?->getMessage());

        $client->addTaxIdentifier(new TaxIdentifier()->setLabel(TaxIdentifierType::VAT_NUMBER)->setValue('BE0123456749')->setCompany($this->company));
        self::getContainer()->get('doctrine')->getManager()->flush();

        self::assertSame(['reported' => 1, 'failed' => 0], $this->report());
    }

    /** Only VAT charged in France falls due on payment: the rest is the client's. */
    public function testOnlyPaymentsWithFrenchVatAreReported(): void
    {
        $this->connect();
        $this->config(SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, '2020-01-01');
        $this->paid($this->invoice($this->client('US'), [[SupplyType::Services, 100000, null]]), 100000);
        $this->paid($this->invoice($this->client('US'), [[SupplyType::Services, 100000, '20']], 'EXP-2'), 120000);

        self::assertSame(['reported' => 3, 'failed' => 0], $this->report());
        self::assertCount(1, $this->payments);
        self::assertSame('EXP-2', $this->payments[0]['invoice_number']);
        self::assertSame([['tax_percent' => '20.00', 'amount' => '1200.00', 'currency_code' => 'EUR']], $this->payments[0]['subtotals']);
    }

    public function testACreditNoteNamesTheInvoiceItCorrects(): void
    {
        $client = $this->client('US');
        $invoice = $this->invoice($client, [[SupplyType::Services, 100000, null]]);

        $creditNote = new CreditNote();
        $creditNote->setCompany($this->company);
        $creditNote->setClient($client);
        $creditNote->setCreditNoteId('AV-1');
        $creditNote->setStatus(CreditNoteStatus::Issued);
        $creditNote->setCreditNoteDate(new DateTimeImmutable('today'));
        $creditNote->setCreditedInvoice($invoice);
        $creditNote->addLine(new CreditNoteLine()->setDescription('Conseil')->setPrice(50000)->setQty(1)->updateTotal());

        $reported = $this->reported($creditNote);

        self::assertSame(['381', 'AV-1', 'EXP-1', '500.00'], [$reported->type, $reported->number, $reported->creditedNumber, $reported->taxExclusiveAmount]);
    }

    private function builder(): ForeignSaleBuilder
    {
        return self::getContainer()->get(ForeignSaleBuilder::class);
    }

    private function reported(Invoice | CreditNote $document): ReportedInvoice
    {
        $reported = $this->builder()->invoice($document);
        self::assertInstanceOf(ReportedInvoice::class, $reported);

        return $reported;
    }

    /**
     * @return list<array<string, ?string>>
     */
    private static function withoutReason(ReportedInvoice $invoice): array
    {
        $subtotals = [];

        foreach ($invoice->subtotals as $subtotal) {
            unset($subtotal['reason']);
            $subtotals[] = $subtotal;
        }

        return $subtotals;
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

    private function client(?string $country, ?string $vatNumber = null, bool $company = true, string $currency = 'EUR'): Client
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Acme Corporation ' . ++$this->clients, 'currencyCode' => $currency, 'isCompany' => $company]);
        self::assertInstanceOf(Client::class, $client);

        if (null !== $country) {
            $address = new Address()->setStreet1('1 Main Street')->setCountry($country);
            $address->setCompany($this->company);
            $client->addAddress($address);
        }

        if (null !== $vatNumber) {
            $identifier = new TaxIdentifier()->setLabel(TaxIdentifierType::VAT_NUMBER)->setValue($vatNumber);
            $identifier->setCompany($this->company);
            $client->addTaxIdentifier($identifier);
        }

        $this->save($client);

        return $client;
    }

    /**
     * @param list<array{0: SupplyType, 1: int, 2: string|null}> $lines
     */
    private function invoice(Client $client, array $lines, string $number = 'EXP-1'): Invoice
    {
        $invoice = new Invoice();
        $invoice->setCompany($this->company);
        $invoice->setClient($client);
        $invoice->setInvoiceId($number);
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setInvoiceDate(new DateTimeImmutable('today'));

        foreach ($lines as [$type, $price, $rate]) {
            $line = new Line()->setDescription($type->value)->setPrice($price)->setQty(1)->setSupplyType($type);

            if (null !== $rate) {
                $line->addTax(new LineTax()->setNameSnapshot('TVA')->setRateSnapshot($rate)->setTypeSnapshot(TaxType::Exclusive)->setCategorySnapshot(TaxCategory::Standard));
            }

            $invoice->addLine($line->updateTotal());
        }

        $this->save($invoice);

        return $invoice;
    }

    private function paid(Invoice $invoice, int $amount): void
    {
        $payment = new Payment();
        $payment->setCompany($this->company);
        $payment->setTotalAmount($amount);
        $payment->setCurrencyCode('EUR');
        $payment->setStatus(PaymentStatus::Captured);
        $payment->setCompleted(new DateTimeImmutable('today'));
        $invoice->addPayment($payment);
        $this->save($payment);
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

            if (str_contains($url, '/b2bint_payments')) {
                $this->payments[] = $sent;
            } else {
                $this->stored[] = $sent;
            }

            return $this->answerLost ? new MockResponse('', ['http_code' => 504]) : new MockResponse((string) json_encode(['data' => [$sent]]));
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
