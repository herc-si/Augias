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

namespace Augias\BillBundle\Tests\Tax;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Tax\FranchiseVatNotice;
use Augias\ClientBundle\Entity\Address;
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
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(FranchiseVatNotice::class)]
final class FranchiseVatNoticeTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;

        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');
    }

    public function testAServiceFromAbroadWithoutVat(): void
    {
        $message = $this->notice()->message($this->bill('US', SupplyType::Services));

        self::assertNotNull($message);
        self::assertStringContainsString('200', $message);
        self::assertStringContainsString('03/2026', $message);
    }

    public function testNothingWhenTheInvoiceBearsVat(): void
    {
        self::assertNull($this->notice()->message($this->bill('US', SupplyType::Services, 20_000)));
    }

    public function testNothingForGoodsNorFromFrance(): void
    {
        self::assertNull($this->notice()->message($this->bill('DE', SupplyType::Goods)));
        self::assertNull($this->notice()->message($this->bill('FR', SupplyType::Services)));
    }

    /**
     * A company that charges VAT deducts what it owes on the same return:
     * nothing worth a warning.
     */
    public function testNothingOutsideTheFranchise(): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '0');

        self::assertNull($this->notice()->message($this->bill('US', SupplyType::Services)));
    }

    private function notice(): FranchiseVatNotice
    {
        return self::getContainer()->get(FranchiseVatNotice::class);
    }

    private function bill(string $country, SupplyType $type, ?int $tax = null): Bill
    {
        $supplier = ClientFactory::createOne(['name' => 'Supplier ' . $country . ' ' . $type->value, 'currencyCode' => 'EUR', 'isCompany' => true]);
        $supplier = $this->entityManager->find(Client::class, $supplier->getId());
        self::assertInstanceOf(Client::class, $supplier);

        $address = new Address()->setStreet1('1 Main Street')->setCountry($country);
        $address->setCompany($supplier->getCompany());
        $supplier->addAddress($address);

        $bill = new Bill();
        $bill->setSupplier($supplier);
        $bill->setTotalAmount(BigInteger::of(100_000 + ($tax ?? 0)));
        $bill->setTaxAmount(null === $tax ? null : BigInteger::of($tax));
        $bill->setCurrencyCode('EUR');
        $bill->setIssueDate(new DateTimeImmutable('2026-03-20'));
        $bill->setStatus(BillStatus::Pending);
        $bill->setSupplyType($type);
        $bill->setCompany($this->entityManager->find(Company::class, $this->company->getId()));

        $this->entityManager->persist($bill);
        $this->entityManager->flush();

        return $bill;
    }
}
