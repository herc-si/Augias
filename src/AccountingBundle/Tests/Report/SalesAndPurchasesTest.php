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

use Augias\AccountingBundle\Action\Report\SalesAndPurchases as Page;
use Augias\AccountingBundle\Dashboard\SalesAndPurchasesWidget;
use Augias\AccountingBundle\Report\SalesAndPurchases;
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
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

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
        self::assertStringContainsString('2026-03;EUR;900,00;0,00;900,00', $csv);
        self::assertStringContainsString('2026;EUR;900,00;200,00;700,00', $csv);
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
