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
use Augias\AccountingBundle\Action\Report\SalesAndPurchases as Page;
use Augias\AccountingBundle\Dashboard\SalesAndPurchasesWidget;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\ActivityNature;
use Augias\AccountingBundle\Enum\DeclarationKind;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\AccountingBundle\Enum\PeriodType;
use Augias\AccountingBundle\Regime\Fr\MicroEntrepriseRegime;
use Augias\AccountingBundle\Report\SalesAndPurchases;
use Augias\AccountingBundle\Service\AccountingPeriodManager;
use Augias\AccountingBundle\Service\DeclarationBuilder;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Entity\BillPayment;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Doctrine\Type\BigIntegerType;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Test\Factory\PaymentFactory;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;
use function array_map;
use function range;

/**
 * « J'ai vendu tant, j'ai acheté tant, il me reste tant », month by month.
 */
#[CoversClass(SalesAndPurchases::class)]
#[CoversClass(Page::class)]
#[CoversClass(SalesAndPurchasesWidget::class)]
#[Group('functional')]
final class SalesAndPurchasesTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    public function testCashIsWhatMovedBeforeTheTaxTheCompanyCollectsOrGetsBack(): void
    {
        $this->vatExempt(false);
        $this->documents();

        $march = $this->report(SalesAndPurchases::CASH)['EUR']['months'][3];
        $april = $this->report(SalesAndPurchases::CASH)['EUR']['months'][4];

        // 1 200,00 received on an invoice of 1 200,00 holding 200,00 of tax and 100,00 of disbursements.
        self::assertSame(90000, $march['sales']->toInt());
        self::assertSame(0, $march['purchases']->toInt());
        // 240,00 paid on a purchase holding 40,00 of VAT.
        self::assertSame(20000, $april['purchases']->toInt());
        self::assertSame(-20000, $april['balance']->toInt());

        $year = $this->report(SalesAndPurchases::CASH)['EUR'];
        self::assertSame(90000, $year['sales']->toInt());
        self::assertSame(20000, $year['purchases']->toInt());
        self::assertSame(70000, $year['balance']->toInt());
    }

    public function testAccrualIsWhatWasInvoicedByTheDocumentsDates(): void
    {
        $this->vatExempt(false);
        $this->documents();

        $report = $this->report(SalesAndPurchases::ACCRUAL)['EUR'];

        self::assertSame(90000, $report['months'][3]['sales']->toInt());
        self::assertSame(20000, $report['months'][3]['purchases']->toInt(), 'Dated on the supplier\'s invoice, not on the payment.');
        self::assertSame(0, $report['months'][4]['purchases']->toInt());
    }

    /**
     * Under the franchise the supplier's VAT is not got back: it is a cost.
     */
    public function testUnderTheFranchisePurchasesCountWhole(): void
    {
        $this->vatExempt(true);
        $this->documents();

        self::assertSame(24000, $this->report(SalesAndPurchases::CASH)['EUR']['purchases']->toInt());
        self::assertSame(24000, $this->report(SalesAndPurchases::ACCRUAL)['EUR']['purchases']->toInt());
    }

    public function testThePageAndItsExport(): void
    {
        $this->vatExempt(false);
        $this->documents();

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        $browser = $this->browser()->actingAs($user);

        $browser
            ->visit('/invoices/reports/sales-and-purchases?year=2026')
            ->assertSuccessful()
            ->assertSeeElement('.report-total')
            ->assertSeeIn('.report-total', '700.00')
            ->visit('/invoices/reports/sales-and-purchases?year=2026&basis=accrual')
            ->assertSuccessful()
            ->visit('/invoices/reports')
            ->assertSeeElement('a[href$="/invoices/reports/sales-and-purchases"]');

        $csv = $browser->visit('/invoices/reports/sales-and-purchases.csv?year=2026')->assertSuccessful()->content();
        self::assertStringContainsString('2026-03;EUR;900,00;0,00;0,00;0,00;900,00', $csv);
        self::assertStringContainsString('2026;EUR;900,00;200,00;0,00;0,00;700,00', $csv);
    }

    /**
     * Paid without an invoice in Augias: written in the book, it is income.
     * What the application writes there mirrors a payment, already counted.
     */
    public function testIncomeWrittenByHandCountsAndAMirroredPaymentDoesNotCountTwice(): void
    {
        $report = self::getContainer()->get(SalesAndPurchases::class);

        $this->entry(LedgerBook::Revenue, 12_000, '2026-08-10');
        $this->entry(LedgerBook::Revenue, 9_000, '2026-08-11')->setSource(LedgerEntrySource::InvoicePayment);
        $this->em->flush();

        self::assertSame(12_000, $report->forYear(2026, SalesAndPurchases::CASH)['EUR']['months'][8]['sales']->toInt());
    }

    /**
     * « Ce que j'ai vraiment gagné »: the spending written by hand, then what
     * each quarter owes on its sales — as filed, or as computed until it is.
     */
    public function testWhatTheActivityOwesAndTheExpensesComeOffWhatIsLeft(): void
    {
        $this->vatExempt(true);
        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(SystemConfig::CURRENCY_CONFIG_PATH, 'EUR');
        $config->set(AccountingSettings::REGIME, MicroEntrepriseRegime::CODE);
        $config->set(AccountingSettings::PRIMARY_ACTIVITY, ActivityNature::ServicesBnc->value);
        $config->set(AccountingSettings::DECLARATION_PERIODICITY, PeriodType::Quarter->value);
        $config->set(AccountingSettings::VAT_EXEMPT, '1');

        $this->entry(LedgerBook::Revenue, 100_000, '2026-02-10');
        $this->entry(LedgerBook::Revenue, 50_000, '2026-05-10');
        // A train ticket with no bill in Augias.
        $this->entry(LedgerBook::Expense, 3_000, '2026-04-15');
        // Mirrors a bill, already counted from the bill: left out.
        $this->entry(LedgerBook::Purchase, 7_000, '2026-04-16')->setSource(LedgerEntrySource::BillPayment);
        $this->em->flush();

        $builder = self::getContainer()->get(DeclarationBuilder::class);
        $periods = self::getContainer()->get(AccountingPeriodManager::class);
        $company = $this->em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $q1 = $builder->forPeriod($periods->periodFor($company, PeriodType::Quarter, new DateTimeImmutable('2026-02-10')), DeclarationKind::SocialContributions);
        $builder->markSubmitted($q1, 'URSSAF-1', null);
        $filed = $q1->getTotalDue()->toInt();
        $estimate = $builder->compute($periods->periodFor($company, PeriodType::Quarter, new DateTimeImmutable('2026-05-10')))->totalDue()->toInt();
        self::assertGreaterThan(0, $filed);
        self::assertGreaterThan(0, $estimate);

        $report = self::getContainer()->get(SalesAndPurchases::class)->forYear(2026, SalesAndPurchases::CASH, new DateTimeImmutable('2026-12-10'))['EUR'];

        self::assertSame(3_000, $report['months'][4]['purchases']->toInt());
        self::assertSame(100_000, $report['months'][2]['sales']->toInt(), 'Money received with no invoice in Augias is income too.');
        self::assertSame(150_000, $report['sales']->toInt());
        self::assertSame($filed, $report['months'][2]['contributions']->toInt(), 'On the month that sold.');
        self::assertFalse($report['months'][2]['estimated']);
        self::assertSame($estimate, $report['months'][5]['contributions']->toInt());
        self::assertTrue($report['months'][5]['estimated'], 'Not filed yet: what it should cost.');
        self::assertSame($filed + $estimate, $report['contributions']->toInt());
        self::assertSame(150_000 - 3_000 - $filed - $estimate, $report['balance']->toInt());
    }

    /**
     * Owed on each month's sales: a quarter's sum follows them, so a month
     * that sold nothing does not swing into the red on its own.
     */
    public function testAPeriodsSumIsSpreadOverItsMonthsBySales(): void
    {
        $zero = BigInteger::zero();
        $months = [];

        foreach (range(1, 12) as $month) {
            $months[$month] = ['sales' => $zero];
        }

        $months[1]['sales'] = BigInteger::of(30_000);
        $months[2]['sales'] = BigInteger::of(60_000);

        $spread = new ReflectionMethod(SalesAndPurchases::class, 'spread');
        $report = self::getContainer()->get(SalesAndPurchases::class);

        $shares = $spread->invoke($report, BigInteger::of(1_000), 1, 3, $months);
        self::assertSame([1 => 333, 2 => 667], array_map(static fn (BigInteger $share): int => $share->toInt(), $shares), 'The rounding goes to the last month with sales.');

        $shares = $spread->invoke($report, BigInteger::of(1_000), 4, 6, $months);
        self::assertSame([6 => 1_000], array_map(static fn (BigInteger $share): int => $share->toInt(), $shares), 'No sale: on the last month.');
    }

    /**
     * 0,30 € kept on 3 €: a cost, on its own, though the client paid 3 €.
     */
    public function testWhatStripeKeptComesOffWhatIsLeft(): void
    {
        $this->vatExempt(true);
        $this->stripePayment(300, 30, '2026-06-10');

        foreach ([SalesAndPurchases::CASH, SalesAndPurchases::ACCRUAL] as $basis) {
            $june = $this->report($basis)['EUR']['months'][6];
            self::assertSame(30, $june['fees']->toInt());
            self::assertSame(0, $june['purchases']->toInt());
        }

        $year = $this->report(SalesAndPurchases::CASH)['EUR'];
        self::assertSame(300, $year['sales']->toInt(), 'The turnover stays what the client paid.');
        self::assertSame(30, $year['fees']->toInt());
        self::assertSame(270, $year['balance']->toInt());

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);
        $this->browser()->actingAs($user)
            ->visit('/invoices/reports/sales-and-purchases?year=2026')
            ->assertSuccessful()
            ->assertSeeIn('.report-table thead', 'Stripe fees')
            ->assertSeeIn('.report-total', '0.30')
            ->assertNotSeeElement('.report-fees-billed');
    }

    /**
     * Stripe's own invoice is the same money: recorded as a purchase, it is
     * not deducted a second time (Rémi, 28/12/2026).
     */
    public function testTheInvoiceStripeSendsIsNotDeductedTwice(): void
    {
        $this->vatExempt(true);
        $this->stripePayment(10_000, 500, '2026-06-10');
        $this->entry(LedgerBook::Expense, 500, '2026-07-01')->setCounterpartyName('Stripe Payments Europe, Ltd.');
        // Another supplier stays a purchase.
        $this->entry(LedgerBook::Expense, 1_000, '2026-07-02');
        $this->em->flush();

        $year = $this->report(SalesAndPurchases::CASH)['EUR'];
        self::assertSame(500, $year['fees']->toInt());
        self::assertSame(500, $year['feesBilled']->toInt());
        self::assertSame(1_000, $year['purchases']->toInt());
        self::assertSame(8_500, $year['balance']->toInt());

        // What Stripe bills beyond the fees known is still a cost.
        $this->entry(LedgerBook::Expense, 200, '2026-08-01')->setCounterpartyName('STRIPE');
        $this->em->flush();
        self::assertSame(8_300, $this->report(SalesAndPurchases::CASH)['EUR']['balance']->toInt());
    }

    /**
     * Another service of Stripe is a cost of its own, even when the invoice
     * of the fees is not recorded (Rémi, 28/12/2026).
     */
    public function testAnotherServiceOfStripeCountsInFull(): void
    {
        $this->vatExempt(true);
        $this->stripePayment(10_000, 500, '2026-06-10');
        $this->entry(LedgerBook::Expense, 1_000, '2026-07-01')->setCounterpartyName('Stripe')->setStripeFees(false);
        // Fees are kept, never paid from the bank account.
        $this->entry(LedgerBook::Expense, 200, '2026-07-02')->setCounterpartyName('Stripe')->setSource(LedgerEntrySource::BankLine);
        $bill = $this->stripeBill(300, '2026-07-03');
        $bill->setStripeFees(false);
        $this->em->flush();

        foreach ([SalesAndPurchases::CASH, SalesAndPurchases::ACCRUAL] as $basis) {
            $year = $this->report($basis)['EUR'];
            self::assertSame(1_500, $year['purchases']->toInt());
            self::assertSame(0, $year['feesBilled']->toInt());
            self::assertSame(500, $year['fees']->toInt());
        }

        // Said to be the fees, it is only counted once.
        $bill->setStripeFees(true);
        $this->em->flush();
        self::assertSame(1_200, $this->report(SalesAndPurchases::CASH)['EUR']['purchases']->toInt());
    }

    public function testASupplierBillOfStripeForLastDecemberIsNotDeductedEither(): void
    {
        $this->vatExempt(true);
        $this->stripePayment(10_000, 500, '2025-12-20');
        $this->stripeBill(500, '2026-01-02');
        $this->em->flush();

        foreach ([SalesAndPurchases::CASH, SalesAndPurchases::ACCRUAL] as $basis) {
            $year = $this->report($basis)['EUR'];
            self::assertSame(0, $year['fees']->toInt(), 'Kept in December: counted that year.');
            self::assertSame(0, $year['purchases']->toInt());
        }
    }

    private function stripeBill(int $amount, string $on): Bill
    {
        $company = $this->em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $supplier = $this->em->find(Client::class, ClientFactory::createOne(['company' => $this->company, 'name' => 'Stripe', 'currencyCode' => 'EUR', 'isSupplier' => true])->getId());
        self::assertInstanceOf(Client::class, $supplier);
        $bill = new Bill();
        $bill->setSupplier($supplier)->setCurrencyCode('EUR')->setCompany($company);
        $bill->setTotalAmount(BigInteger::of($amount))->setIssueDate(new DateTimeImmutable($on))->setStatus(BillStatus::Paid);
        $this->em->persist($bill);
        $payment = new BillPayment();
        $payment->setCompany($company);
        $payment->setBill($bill)->setAmount(BigInteger::of($amount))->setCurrencyCode('EUR')->setPaidDate(new DateTimeImmutable($on))->setMethod(BillPaymentMethod::CreditCard);
        $this->em->persist($payment);

        return $bill;
    }

    private function stripePayment(int $amount, int $fee, string $on): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => InvoiceStatus::Draft, 'invoiceDate' => new DateTimeImmutable($on)]);
        $this->amounts(Invoice::class, $invoice->getId(), ['total' => $amount, 'tax' => 0, 'disbursementTotal' => 0, 'balance' => 0]);
        PaymentFactory::createOne(['company' => $this->company, 'client' => $client, 'invoice' => $invoice, 'status' => PaymentStatus::Captured, 'totalAmount' => $amount, 'fee' => $fee, 'currencyCode' => 'EUR', 'created' => new DateTimeImmutable($on . ' 10:00:00'), 'method' => PaymentMethodFactory::new(['company' => $this->company, 'gatewayName' => 'stripe'])]);
    }

    private function documents(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Atelier Dupont', 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => InvoiceStatus::Paid, 'invoiceDate' => new DateTimeImmutable('2026-03-10')]);
        $this->amounts(Invoice::class, $invoice->getId(), ['total' => 120000, 'tax' => 20000, 'disbursementTotal' => 10000, 'balance' => 0]);
        // A draft: left out.
        $draft = InvoiceFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => InvoiceStatus::Draft, 'invoiceDate' => new DateTimeImmutable('2026-03-11')]);
        $this->amounts(Invoice::class, $draft->getId(), ['total' => 999900, 'tax' => 0, 'disbursementTotal' => 0, 'balance' => 999900]);

        PaymentFactory::createOne(['company' => $this->company, 'client' => $client, 'invoice' => $invoice, 'status' => PaymentStatus::Captured, 'totalAmount' => 120000, 'currencyCode' => 'EUR', 'created' => new DateTimeImmutable('2026-03-20 10:00:00'), 'method' => PaymentMethodFactory::new(['company' => $this->company, 'gatewayName' => 'cash'])]);

        $company = $this->em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $supplier = $this->em->find(Client::class, ClientFactory::createOne(['company' => $this->company, 'name' => 'Fournitures Martin', 'currencyCode' => 'EUR', 'isSupplier' => true])->getId());
        self::assertInstanceOf(Client::class, $supplier);

        $bill = new Bill();
        $bill->setSupplier($supplier)->setCurrencyCode('EUR')->setCompany($company);
        $bill->setTotalAmount(BigInteger::of(24000))->setTaxAmount(BigInteger::of(4000));
        $bill->setIssueDate(new DateTimeImmutable('2026-03-05'))->setStatus(BillStatus::Paid);
        $this->em->persist($bill);

        $payment = new BillPayment();
        $payment->setCompany($company);
        $payment->setBill($bill)->setAmount(BigInteger::of(24000))->setCurrencyCode('EUR')->setPaidDate(new DateTimeImmutable('2026-04-02'))->setMethod(BillPaymentMethod::CreditCard);
        $this->em->persist($payment);

        $draftBill = new Bill();
        $draftBill->setSupplier($supplier)->setCurrencyCode('EUR')->setCompany($company);
        $draftBill->setTotalAmount(BigInteger::of(888800))->setIssueDate(new DateTimeImmutable('2026-03-06'))->setStatus(BillStatus::Draft);
        $this->em->persist($draftBill);

        $this->em->flush();
    }

    private function entry(LedgerBook $book, int $amount, string $on): LedgerEntry
    {
        $company = $this->em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        $entry = new LedgerEntry()
            ->setBook($book)
            ->setEntryDate(new DateTimeImmutable($on))
            ->setLabel('Operation')
            ->setCounterpartyName('Someone')
            ->setAmount(BigInteger::of($amount))
            ->setCurrencyCode('EUR')
            ->setActivityNature(ActivityNature::ServicesBnc)
            ->setPeriod(self::getContainer()->get(AccountingPeriodManager::class)->periodFor($company, PeriodType::Quarter, new DateTimeImmutable($on)));
        $entry->setCompany($company);
        $this->em->persist($entry);

        return $entry;
    }

    /**
     * @return array<string, mixed>
     */
    private function report(string $basis): array
    {
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());

        return self::getContainer()->get(SalesAndPurchases::class)->forYear(2026, $basis);
    }

    private function vatExempt(bool $exempt): void
    {
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, $exempt ? '1' : '0');
    }

    /**
     * @param class-string       $class
     * @param array<string, int> $amounts
     */
    private function amounts(string $class, mixed $id, array $amounts): void
    {
        $update = $this->em->createQueryBuilder()->update($class, 'd')->where('d.id = :id')->setParameter('id', $id, UlidType::NAME);

        foreach ($amounts as $field => $amount) {
            $update->set('d.' . $field, ':' . $field)->setParameter($field, BigInteger::of($amount), BigIntegerType::NAME);
        }

        $update->getQuery()->execute();
    }
}
