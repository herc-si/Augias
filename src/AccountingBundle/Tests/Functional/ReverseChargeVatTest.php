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
use Augias\AccountingBundle\Enum\ActivityNature;
use Augias\AccountingBundle\Enum\DeclarationKind;
use Augias\AccountingBundle\Enum\PeriodType;
use Augias\AccountingBundle\Model\DeclarationLine;
use Augias\AccountingBundle\Model\DeclarationResult;
use Augias\AccountingBundle\Regime\Fr\MicroEntrepriseRegime;
use Augias\AccountingBundle\Regime\Fr\ReelNormalRegime;
use Augias\AccountingBundle\Service\AccountingPeriodManager;
use Augias\AccountingBundle\Service\AccountingProfileProvider;
use Augias\AccountingBundle\Service\DeclarationBuilder;
use Augias\AccountingBundle\Service\LedgerFeeder;
use Augias\AccountingBundle\Service\VatReturnCalculator;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Tax\ReverseCharge;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use function array_map;

/**
 * The VAT a company accounts for itself on what it buys from a business
 * abroad that charged none: due, and deductible, on the same return
 * (CGI art. 283-1, 283-2 and 256 bis).
 */
#[CoversClass(ReverseCharge::class)]
#[CoversClass(LedgerFeeder::class)]
#[CoversClass(VatReturnCalculator::class)]
#[Group('functional')]
final class ReverseChargeVatTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;

        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(SystemConfig::CURRENCY_CONFIG_PATH, 'EUR');
        $config->set(AccountingSettings::REGIME, ReelNormalRegime::CODE);
        $config->set(AccountingSettings::PRIMARY_ACTIVITY, ActivityNature::SaleOfGoods->value);
        $config->set(AccountingSettings::DECLARATION_PERIODICITY, PeriodType::Quarter->value);
        $config->set(AccountingSettings::VAT_EXEMPT, '0');
    }

    /**
     * @return iterable<string, array{0: string, 1: SupplyType, 2: string}>
     */
    public static function purchases(): iterable
    {
        yield 'services from the Union' => ['IE', SupplyType::Services, 'accounting.declaration.line.vat_reverse_charge'];
        yield 'services from outside the Union' => ['US', SupplyType::Services, 'accounting.declaration.line.vat_reverse_charge'];
        yield 'goods from the Union' => ['DE', SupplyType::Goods, 'accounting.declaration.line.vat_intra_eu_acquisition'];
    }

    /**
     * Owed and deducted in the same quarter: nothing to pay, but both on the
     * return, and none of it counted as what the company sold.
     */
    #[DataProvider('purchases')]
    public function testDueAndDeductedOnTheSameReturn(string $country, SupplyType $type, string $label): void
    {
        $this->bill($this->supplier($country), $type);

        $return = $this->vatReturn();

        self::assertSame([
            [$label, '100000', '20', '20000'],
            ['accounting.declaration.line.vat_deductible', '0', '0', '-20000'],
        ], $this->lines($return));
        self::assertSame('0', (string) $return->totalDue());
        self::assertSame('0', (string) $return->turnover);
    }

    public function testAtTheRateChosen(): void
    {
        $this->bill($this->supplier('IE'), SupplyType::Services, rate: '5.5');

        self::assertSame(['accounting.declaration.line.vat_reverse_charge', '100000', '5.5', '5500'], $this->lines($this->vatReturn())[0]);
    }

    /** Imports go through customs; a supplier in France charges its VAT. */
    public function testNotOnAnImportNorFromASupplierInFrance(): void
    {
        $this->bill($this->supplier('US'), SupplyType::Goods);
        $this->bill($this->supplier('FR'), SupplyType::Services);

        self::assertSame([], $this->lines($this->vatReturn()));
    }

    /** Charged by the supplier: deducted as any other, nothing accounted for. */
    public function testNotWhenTheSupplierChargedVat(): void
    {
        $this->bill($this->supplier('DE'), SupplyType::Goods, tax: 20_000);

        self::assertSame([['accounting.declaration.line.vat_deductible', '0', '0', '-20000']], $this->lines($this->vatReturn()));
    }

    public function testNotOnADraft(): void
    {
        $this->bill($this->supplier('IE'), SupplyType::Services, status: BillStatus::Draft);

        self::assertSame([], $this->lines($this->vatReturn()));
    }

    /**
     * Cancelled later: on the return for the day it was, both the VAT due
     * and its deduction are taken back.
     */
    public function testCancellingTakesBothBack(): void
    {
        $bill = $this->bill($this->supplier('IE'), SupplyType::Services);
        $bill = $this->entityManager->find(Bill::class, $bill->getId());
        self::assertInstanceOf(Bill::class, $bill);
        $bill->setStatus(BillStatus::Cancelled);
        $this->entityManager->flush();

        $return = $this->vatReturn(new DateTimeImmutable('today'));

        self::assertSame([
            ['accounting.declaration.line.vat_reverse_charge', '-100000', '20', '-20000'],
            ['accounting.declaration.line.vat_deduction_reversed', '0', '0', '20000'],
        ], $this->lines($return));
        self::assertSame('0', (string) $return->totalDue());
    }

    /**
     * In franchise en base: services bought from abroad owe their VAT, with
     * nothing to deduct, and only that period owes a return; goods from the
     * Union do not (under 10 000 € a year).
     */
    public function testUnderTheFranchiseOnlyServicesOweAndNothingIsDeducted(): void
    {
        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(AccountingSettings::REGIME, MicroEntrepriseRegime::CODE);
        $config->set(AccountingSettings::PRIMARY_ACTIVITY, ActivityNature::ServicesBnc->value);
        $config->set(AccountingSettings::VAT_EXEMPT, '1');
        $config->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');

        $this->bill($this->supplier('US'), SupplyType::Services);
        $this->bill($this->supplier('DE'), SupplyType::Goods);

        $return = $this->vatReturn();

        self::assertSame([['accounting.declaration.line.vat_reverse_charge', '100000', '20', '20000']], $this->lines($return));
        self::assertSame('20000', (string) $return->totalDue());

        $builder = self::getContainer()->get(DeclarationBuilder::class);
        $profile = self::getContainer()->get(AccountingProfileProvider::class)->forCompany($this->entityManager->find(Company::class, $this->company->getId()));
        $manager = self::getContainer()->get(AccountingPeriodManager::class);
        $company = $this->entityManager->find(Company::class, $this->company->getId());

        self::assertContains(DeclarationKind::Vat, $builder->kindsOwed($profile, $manager->periodFor($company, PeriodType::Quarter, new DateTimeImmutable('2026-03-20'))));
        self::assertNotContains(DeclarationKind::Vat, $builder->kindsOwed($profile, $manager->periodFor($company, PeriodType::Quarter, new DateTimeImmutable('2026-06-20'))));
    }

    /**
     * A service from a business abroad that charged VAT, as Anthropic charges
     * French VAT to a company without a VAT number: already paid, nothing owed
     * and no return (Rémi, 09/12/2026).
     */
    public function testUnderTheFranchiseNotWhenTheSupplierChargedVat(): void
    {
        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(AccountingSettings::REGIME, MicroEntrepriseRegime::CODE);
        $config->set(AccountingSettings::PRIMARY_ACTIVITY, ActivityNature::ServicesBnc->value);
        $config->set(AccountingSettings::VAT_EXEMPT, '1');
        $config->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');

        $this->bill($this->supplier('US'), SupplyType::Services, 20_000);

        $builder = self::getContainer()->get(DeclarationBuilder::class);
        $profile = self::getContainer()->get(AccountingProfileProvider::class)->forCompany($this->entityManager->find(Company::class, $this->company->getId()));
        $manager = self::getContainer()->get(AccountingPeriodManager::class);
        $company = $this->entityManager->find(Company::class, $this->company->getId());

        self::assertNotContains(DeclarationKind::Vat, $builder->kindsOwed($profile, $manager->periodFor($company, PeriodType::Quarter, new DateTimeImmutable('2026-03-20'))));
    }

    private function supplier(string $country): Client
    {
        $supplier = ClientFactory::createOne(['name' => 'Supplier ' . $country, 'currencyCode' => 'EUR', 'isCompany' => true]);
        self::assertInstanceOf(Client::class, $supplier);
        $supplier = $this->entityManager->find(Client::class, $supplier->getId());
        self::assertInstanceOf(Client::class, $supplier);

        $address = new Address()->setStreet1('1 Main Street')->setCountry($country);
        $address->setCompany($supplier->getCompany());
        $supplier->addAddress($address);
        $this->entityManager->flush();

        return $supplier;
    }

    private function bill(Client $supplier, SupplyType $type, ?int $tax = null, ?string $rate = null, BillStatus $status = BillStatus::Pending): Bill
    {
        $bill = new Bill();
        $bill->setSupplier($supplier);
        $bill->setTotalAmount(BigInteger::of(null === $tax ? 100_000 : 100_000 + $tax));
        $bill->setTaxAmount(null === $tax ? null : BigInteger::of($tax));
        $bill->setCurrencyCode('EUR');
        $bill->setIssueDate(new DateTimeImmutable('2026-03-20'));
        $bill->setStatus($status);
        $bill->setSupplyType($type);
        $bill->setReverseChargeRate($rate);
        $bill->setCompany($this->entityManager->find(Company::class, $this->company->getId()));

        $this->entityManager->persist($bill);
        $this->entityManager->flush();

        return $bill;
    }

    private function vatReturn(?DateTimeImmutable $date = null): DeclarationResult
    {
        $period = self::getContainer()->get(AccountingPeriodManager::class)
            ->periodFor($this->entityManager->find(Company::class, $this->company->getId()), PeriodType::Quarter, $date ?? new DateTimeImmutable('2026-03-20'));
        $this->entityManager->flush();

        return self::getContainer()->get(VatReturnCalculator::class)->calculate($period, 'EUR');
    }

    /**
     * @return list<array{string, string, string, string}>
     */
    private function lines(DeclarationResult $return): array
    {
        return array_map(
            static fn (DeclarationLine $line): array => [$line->labelKey, (string) $line->base, (string) $line->rate, (string) $line->amount],
            $return->lines,
        );
    }
}
