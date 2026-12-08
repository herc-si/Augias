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

namespace Augias\BillBundle\Tests\Import;

use Augias\BillBundle\Import\SellerAddress;
use Augias\BillBundle\Import\SupplierDetails;
use Augias\BillBundle\Import\SupplierInvoice;
use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Registry\CompanyRegistry;
use Augias\ClientBundle\Tests\Registry\CompanyRegistryTest;
use Augias\CoreBundle\Entity\Company;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The record of the supplier an imported invoice comes from.
 */
#[CoversClass(SupplierDetails::class)]
final class SupplierDetailsTest extends TestCase
{
    private int $asked = 0;

    #[TestWith(['306138900', null])]
    #[TestWith(['306 138 900 01294', null])]
    #[TestWith(['FR51306138900', null])]
    #[TestWith([null, 'FR 51 306138900'])]
    public function testAFrenchSupplierIsFilledInFromTheRegister(?string $identifier, ?string $vatNumber): void
    {
        $supplier = $this->supplier();

        $this->details(new JsonMockResponse(CompanyRegistryTest::DECATHLON))->complete($supplier, $this->invoice($identifier, $vatNumber));

        self::assertSame('30613890001294', $supplier->getSiret());
        self::assertSame('306138900', $supplier->getSiren());
        self::assertSame('FR51306138900', $supplier->getVatNumber());
        $address = $supplier->getAddresses()->first();
        self::assertInstanceOf(Address::class, $address);
        self::assertSame(['4 BOULEVARD DE MONS', '59650', "VILLENEUVE-D'ASCQ", 'FR'], [$address->getStreet1(), $address->getZip(), $address->getCity(), $address->getCountry()]);
    }

    public function testAForeignSupplierIsFilledInFromTheInvoice(): void
    {
        $supplier = $this->supplier();

        $this->details()->complete($supplier, $this->invoice('IE1234567AB', null, self::abroad()));

        self::assertSame(0, $this->asked);
        self::assertNull($supplier->getSiret());
        self::assertNull($supplier->getSiren());
        self::assertSame('IE1234567AB', $supplier->getVatNumber());
        $address = $supplier->getAddresses()->first();
        self::assertInstanceOf(Address::class, $address);
        self::assertSame(['1 Main Street', '94104', 'San Francisco', 'CA', 'US'], [$address->getStreet1(), $address->getZip(), $address->getCity(), $address->getState(), $address->getCountry()]);
    }

    public function testWithoutTheRegisterTheInvoiceIsUsed(): void
    {
        $supplier = $this->supplier();

        $this->details(new MockResponse('', ['http_code' => 503]))->complete($supplier, $this->invoice('306138900', null, new SellerAddress('4 bd de Mons', null, '59650', 'Villeneuve', null, 'FR')));

        self::assertNull($supplier->getSiret());
        self::assertSame('306138900', $supplier->getSiren());
        self::assertCount(1, $supplier->getAddresses());
    }

    #[TestWith(['306138900'])]
    #[TestWith(['FR51306138900'])]
    public function testANumberKeptWithoutItsNameIsNamed(string $identifier): void
    {
        $supplier = $this->supplier()->addTaxIdentifier(new TaxIdentifier()->setLabel('Tax ID')->setValue('306138900'));

        $this->details(new JsonMockResponse(CompanyRegistryTest::DECATHLON))->complete($supplier, $this->invoice($identifier));

        self::assertCount(3, $supplier->getTaxIdentifiers());
        self::assertSame('306138900', $supplier->getSiren());
        self::assertSame('30613890001294', $supplier->getSiret());
    }

    public function testWhatIsThereStays(): void
    {
        $supplier = $this->supplier()->setSiret('30613890000015')->addAddress(new Address()->setCity('Lille'));

        $this->details(new JsonMockResponse(CompanyRegistryTest::DECATHLON))->complete($supplier, $this->invoice('306138900'));

        self::assertSame('30613890000015', $supplier->getSiret());
        self::assertSame('FR51306138900', $supplier->getVatNumber());
        self::assertCount(1, $supplier->getAddresses());

        // Nothing is missing any more: the register is not asked again.
        $this->details()->complete($supplier, $this->invoice('306138900'));
        self::assertSame(1, $this->asked);
    }

    public function testASupplierWhoIsAClientIsLeftAlone(): void
    {
        $supplier = $this->supplier()->setIsClient(true);

        $this->details()->complete($supplier, $this->invoice('306138900', null, self::abroad()));

        self::assertCount(0, $supplier->getTaxIdentifiers());
        self::assertCount(0, $supplier->getAddresses());
        self::assertSame(0, $this->asked);
    }

    private function supplier(): Client
    {
        return new Client()->setCompany(new Company())->setName('Supplier')->setIsClient(false)->setIsSupplier(true);
    }

    private function invoice(?string $identifier, ?string $vatNumber = null, ?SellerAddress $address = null): SupplierInvoice
    {
        return new SupplierInvoice('F-1', null, null, 'EUR', BigDecimal::of('12.00'), null, 'Supplier', $identifier, '380', sellerVatNumber: $vatNumber, sellerAddress: $address);
    }

    private static function abroad(): SellerAddress
    {
        return new SellerAddress('1 Main Street', null, '94104', 'San Francisco', 'CA', 'US');
    }

    private function details(?MockResponse $answer = null): SupplierDetails
    {
        return new SupplierDetails(new CompanyRegistry(new MockHttpClient(function () use ($answer): MockResponse {
            ++$this->asked;

            return $answer ?? new JsonMockResponse(['results' => []]);
        }), new ArrayAdapter(), new NullLogger()));
    }
}
