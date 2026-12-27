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

namespace Augias\AccountingBundle\Tests\Report;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\PeriodType;
use Augias\AccountingBundle\Enum\TaxHeading;
use Augias\AccountingBundle\Fec\FecAccounts;
use Augias\AccountingBundle\Regime\Fr\MicroEntrepriseRegime;
use Augias\AccountingBundle\Report\Form2035;
use Augias\AccountingBundle\Report\SalesAndPurchases;
use Augias\AccountingBundle\Repository\LedgerEntryRepository;
use Augias\AccountingBundle\Service\AccountingPeriodManager;
use Augias\AccountingBundle\Service\IncomeAndExpensesSetup;
use Augias\AccountingBundle\Service\TurnoverCalculator;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Entity\BillPayment;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * A nurse's year on the lines of the 2035-A.
 */
#[CoversClass(Form2035::class)]
#[CoversClass(TaxHeading::class)]
final class Form2035Test extends WebTestCase
{
    use DoctrineTestTrait;
    use EnsureApplicationInstalled;
    use HasBrowser;

    protected function setUp(): void
    {
        parent::setUp();

        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(SystemConfig::CURRENCY_CONFIG_PATH, 'EUR');
        self::getContainer()->get(IncomeAndExpensesSetup::class)->apply();
    }

    public function testTheYearFallsOnTheLinesOfTheForm(): void
    {
        $this->year();
        $form = self::getContainer()->get(Form2035::class)->forYear($this->company(), 2026, 'EUR');

        self::assertSame([500_000, 40_000, 0, 10_000], array_map(static fn (array $row): int => $row['amount']->toInt(), $form['income']));
        self::assertSame(460_000, $form['netReceipts']->toInt(), 'What is passed on to a stand-in comes off the receipts.');
        self::assertSame(470_000, $form['totalIncome']->toInt());

        $expenses = array_column($form['expenses'], 'amount', 'line');
        self::assertSame(90_000, $expenses[25]->toInt(), 'Compulsory and Madelin contributions share the line.');
        self::assertSame(70_000, $form['parts']['BT']->toInt());
        self::assertSame(20_000, $form['parts']['BZ']->toInt());
        self::assertSame(15_000, $form['subtotals']['BJ']->toInt());
        self::assertSame(105_000, $form['totalExpenses']->toInt());
        self::assertSame(365_000, $form['result']->toInt());

        // Paid, and not an expense of the year; never seen by the total.
        self::assertSame(120_000, $form['outside']['fixed_asset']->toInt());
        self::assertSame(200_000, $form['outside']['personal']->toInt());
        self::assertSame(300_000, $form['outside']['contribution']->toInt());
        self::assertSame(1, $form['unfiled']['purchase']['count']);
        self::assertSame(3_300, $form['unfiled']['purchase']['amount']->toInt());
        self::assertArrayNotHasKey('revenue', $form['unfiled']);
    }

    /**
     * Money of one's own is on the account, and neither earned nor spent.
     */
    public function testOwnMoneyIsNeitherIncomeNorExpense(): void
    {
        $this->entry(LedgerBook::Revenue, 50_000, TaxHeading::Receipts);
        $this->entry(LedgerBook::Revenue, 300_000, TaxHeading::Contribution);
        $this->entry(LedgerBook::Purchase, 200_000, TaxHeading::Personal);
        $this->em->flush();

        $report = self::getContainer()->get(SalesAndPurchases::class)->forYear(2026, SalesAndPurchases::CASH)['EUR'];
        self::assertSame(50_000, $report['sales']->toInt());
        self::assertSame(0, $report['purchases']->toInt());

        $turnover = self::getContainer()->get(TurnoverCalculator::class)->yearToDate($this->company(), 'EUR', new DateTimeImmutable('2026-12-31'));
        self::assertSame(50_000, $turnover->total()->toInt());
    }

    public function testASupplierIsRememberedUnderItsLastHeading(): void
    {
        $this->entry(LedgerBook::Purchase, 1_000, TaxHeading::Office, '2026-01-10')->setCounterpartyName('Orange');
        $this->entry(LedgerBook::Purchase, 1_000, TaxHeading::OtherManagement, '2026-02-10')->setCounterpartyName('Orange');
        $this->entry(LedgerBook::Purchase, 1_000, null, '2026-03-10')->setCounterpartyName('Orange');
        $this->em->flush();

        $entries = self::getContainer()->get(LedgerEntryRepository::class);
        self::assertSame(TaxHeading::OtherManagement, $entries->lastHeadingFor($this->company(), LedgerBook::Purchase, 'ORANGE'));
        self::assertNull($entries->lastHeadingFor($this->company(), LedgerBook::Purchase, 'Someone else'));
    }

    /**
     * A supplier's payment is filed as the last one was. Nothing is recovered
     * on it either: a health professional is exempt, so the VAT the bill shows
     * is part of what the purchase cost.
     */
    public function testASupplierPaymentTakesTheLastHeadingAndCostsItsVat(): void
    {
        $this->entry(LedgerBook::Purchase, 1_000, TaxHeading::Purchases)->setCounterpartyName('Medical Supplies');
        $this->em->flush();

        $supplier = ClientFactory::createOne(['name' => 'Medical Supplies', 'currencyCode' => 'EUR']);
        $bill = new Bill();
        $bill->setSupplier($this->em->find(Client::class, $supplier->getId()));
        $bill->setTotalAmount(BigInteger::of(12_000));
        $bill->setTaxAmount(BigInteger::of(2_000));
        $bill->setCurrencyCode('EUR');
        $bill->setIssueDate(new DateTimeImmutable('2026-05-05'));
        $bill->setCompany($this->company());
        $this->em->persist($bill);

        $payment = new BillPayment();
        $payment->setBill($bill);
        $payment->setAmount(BigInteger::of(12_000));
        $payment->setCurrencyCode('EUR');
        $payment->setPaidDate(new DateTimeImmutable('2026-05-15'));
        $payment->setMethod(BillPaymentMethod::BankTransfer);
        $payment->setCompany($this->company());
        $this->em->persist($payment);
        $this->em->flush();

        $expenses = array_column(self::getContainer()->get(Form2035::class)->forYear($this->company(), 2026, 'EUR')['expenses'], 'amount', 'line');
        self::assertSame(13_000, $expenses[8]->toInt());
    }

    public function testThePageItsExportAndTheEntryForm(): void
    {
        $this->year();
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        $browser = $this->browser()->actingAs($user);
        $browser->visit('/accounting/form-2035?year=2026')
            ->assertSuccessful()
            ->assertSee('Expenses to be filed: 1')
            ->assertSee('Vehicle costs')
            ->assertSeeIn('#form-2035-result', '3,650')
            ->visit('/accounting/book/purchase')
            ->assertSee('Vehicle')
            ->assertSee('To be filed')
            ->visit('/accounting/book/purchase/entry/add')
            ->fillField('ledger_entry[entryDate]', '2026-05-02')
            ->fillField('ledger_entry[amount]', '40')
            ->fillField('ledger_entry[label]', 'Fuel')
            ->fillField('ledger_entry[counterpartyName]', 'Station')
            ->selectFieldOption('ledger_entry[heading]', 'vehicle')
            ->click('Save')
            ->assertOn('/accounting/book/purchase');

        $saved = $this->em->getRepository(LedgerEntry::class)->findOneBy(['label' => 'Fuel']);
        self::assertSame(TaxHeading::Vehicle, $saved?->getHeading());

        $csv = $browser->visit('/accounting/form-2035.csv?year=2026')->assertSuccessful()->content();
        self::assertStringContainsString('23;;Vehicle costs;190,00', $csv);
        self::assertStringContainsString('34;CA;Surplus;3610,00', $csv);
    }

    public function testOnlyALiberalProfessionHasThePage(): void
    {
        self::getContainer()->get(SystemConfig::class)->set(AccountingSettings::REGIME, MicroEntrepriseRegime::CODE);
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        $this->browser()->actingAs($user)
            ->visit('/accounting/form-2035')
            ->assertStatus(404)
            ->visit('/accounting/book/revenue/entry/add')
            ->assertNotSeeElement('[name="ledger_entry[heading]"]');
    }

    public function testEveryHeadingIsNamedAndHasAnAccount(): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);

        foreach (TaxHeading::cases() as $heading) {
            self::assertArrayHasKey($heading->account(), FecAccounts::LABELS);

            foreach (['fr', 'en'] as $locale) {
                self::assertNotSame($heading->translationKey(), $translator->trans($heading->translationKey(), [], null, $locale));

                if (null !== $heading->line()) {
                    $key = 'accounting.form_2035.lines.' . $heading->line();
                    self::assertNotSame($key, $translator->trans($key, [], null, $locale));
                }
            }
        }

        self::assertCount(count(TaxHeading::cases()), [...TaxHeading::forBook(LedgerBook::Revenue), ...TaxHeading::forBook(LedgerBook::Purchase)]);
    }

    private function year(): void
    {
        $this->entry(LedgerBook::Revenue, 500_000, TaxHeading::Receipts);
        $this->entry(LedgerBook::Revenue, 10_000, TaxHeading::OtherGains);
        $this->entry(LedgerBook::Revenue, 300_000, TaxHeading::Contribution);
        $this->entry(LedgerBook::Revenue, 99_000, TaxHeading::Receipts, '2025-12-31');
        $this->entry(LedgerBook::Purchase, 40_000, TaxHeading::FeesPassedOn);
        $this->entry(LedgerBook::Purchase, 70_000, TaxHeading::SocialContributions);
        $this->entry(LedgerBook::Purchase, 20_000, TaxHeading::Madelin);
        $this->entry(LedgerBook::Purchase, 15_000, TaxHeading::Vehicle);
        $this->entry(LedgerBook::Purchase, 120_000, TaxHeading::FixedAsset);
        $this->entry(LedgerBook::Purchase, 200_000, TaxHeading::Personal);
        $this->entry(LedgerBook::Purchase, 3_300, null);
        $this->em->flush();
    }

    private function entry(LedgerBook $book, int $amount, ?TaxHeading $heading, string $on = '2026-04-10'): LedgerEntry
    {
        $company = $this->company();
        $entry = new LedgerEntry()
            ->setBook($book)
            ->setEntryDate(new DateTimeImmutable($on))
            ->setLabel('Operation')
            ->setCounterpartyName('Someone')
            ->setAmount(BigInteger::of($amount))
            ->setCurrencyCode('EUR')
            ->setHeading($heading)
            ->setPeriod(self::getContainer()->get(AccountingPeriodManager::class)->periodFor($company, PeriodType::Quarter, new DateTimeImmutable($on)));
        $entry->setCompany($company);
        $this->em->persist($entry);

        return $entry;
    }

    private function company(): Company
    {
        $company = $this->em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        return $company;
    }
}
