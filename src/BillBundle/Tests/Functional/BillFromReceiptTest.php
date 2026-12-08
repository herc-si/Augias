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

namespace Augias\BillBundle\Tests\Functional;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Manager\BillManager;
use Augias\BillBundle\Repository\BillRepository;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Registry\CompanyRegistry;
use Augias\ClientBundle\Tests\Registry\CompanyRegistryTest;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Filing an electronic invoice that arrived from a supplier nobody has met yet.
 *
 * Written as a functional test on purpose. The listener's own tests mock the
 * entity manager, so they cannot see what actually broke here: the row the
 * database refused.
 */
#[CoversClass(BillManager::class)]
#[Group('functional')]
final class BillFromReceiptTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
    }

    /**
     * The import runs from a cron with no company selected — it walks every
     * tenant with the multi-tenancy filter switched off — so nothing fills in
     * the company for it. Creating a supplier creates a credit balance inside
     * `Client::__construct()`, and that row was left without one:
     * `NOT NULL constraint failed: client_credit.company_id`, followed by a
     * closed EntityManager that took the rest of the batch with it.
     */
    public function testAnInvoiceFromAnUnknownSupplierIsFiledWithNoCompanySelected(): void
    {
        $receipt = $this->receipt();

        // What the import cron looks like: no company selected and the
        // multi-tenancy filter off, because it walks every tenant in turn.
        $this->runAsTheImportCron();

        $bill = self::getContainer()->get(BillManager::class)->createFromReceipt($receipt);

        self::assertInstanceOf(Bill::class, $bill);
        self::assertSame('FA-2026-0001', $bill->getBillNumber());

        $supplier = $bill->getSupplier();

        self::assertTrue($supplier->isSupplier());
        self::assertSame('Burger Queen', $supplier->getName());
        self::assertSame(
            $this->companyReference()->getId(),
            $supplier->getCompany()->getId(),
        );
        // The credit balance the client's constructor made travels with it.
        self::assertSame(
            $this->companyReference()->getId(),
            $supplier->getCredit()->getCompany()->getId(),
        );
    }

    /**
     * And the second invoice of the same batch lands too — the point of the
     * failure was not one unfiled invoice but an EntityManager that closed
     * behind it.
     */
    public function testASecondInvoiceInTheSameBatchStillLands(): void
    {
        $first = $this->receipt('FA-2026-0001', '438907');
        $second = $this->receipt('FA-2026-0002', '462306');

        $this->runAsTheImportCron();

        $manager = self::getContainer()->get(BillManager::class);

        $manager->createFromReceipt($first);
        $manager->createFromReceipt($second);

        self::assertCount(2, self::getContainer()->get(BillRepository::class)->findAll());
        // One supplier, not two: the second invoice matched the first's tax
        // identifier rather than creating another Burger Queen.
        self::assertCount(1, $this->entityManager->getRepository(Client::class)->findBy(['isSupplier' => true]));
    }

    /**
     * A purchase already written down — HERC SI's subscription, recorded paid
     * by card when Stripe took the money — takes its e-invoice when it
     * arrives, rather than a second purchase being made (19/11/2026).
     */
    public function testTheInvoiceOfAPurchaseAlreadyRecordedIsAttachedToIt(): void
    {
        $first = $this->receipt('FA-2026-0001', '438907');
        $this->runAsTheImportCron();
        $manager = self::getContainer()->get(BillManager::class);
        $recorded = $manager->createFromReceipt($first);
        $recorded->setElectronicInvoiceReceipt(null);
        $this->entityManager->flush();

        $arrived = $this->receipt('FA-2026-0001', '438999');
        $bill = $manager->createFromReceipt($arrived);

        self::assertSame($recorded->getId()?->toRfc4122(), $bill->getId()?->toRfc4122());
        self::assertSame($arrived, $bill->getElectronicInvoiceReceipt());
        self::assertCount(1, self::getContainer()->get(BillRepository::class)->findAll());
    }

    /**
     * The platform gives a name and a number: the rest comes from the
     * companies register, when it answers.
     */
    #[TestWith([200])]
    #[TestWith([503])]
    public function testTheSupplierIsCompletedFromTheRegister(int $status): void
    {
        $answer = 200 === $status ? new JsonMockResponse(CompanyRegistryTest::DECATHLON) : new MockResponse('', ['http_code' => $status]);
        self::getContainer()->set(CompanyRegistry::class, new CompanyRegistry(new MockHttpClient($answer), new ArrayAdapter(), new NullLogger()));

        $receipt = $this->receipt()->setSellerIdentifier('306138900');
        $this->runAsTheImportCron();

        $supplier = self::getContainer()->get(BillManager::class)->createFromReceipt($receipt)->getSupplier();
        $this->entityManager->refresh($supplier);

        self::assertSame('306138900', $supplier->getSiren());
        self::assertSame(200 === $status ? '30613890001294' : null, $supplier->getSiret());
        self::assertSame(200 === $status ? 'FR51306138900' : null, $supplier->getVatNumber());
        self::assertCount(200 === $status ? 1 : 0, $supplier->getAddresses());
    }

    private function runAsTheImportCron(): void
    {
        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);
        $selector->reset();

        self::assertNull($selector->getCompany(), 'The premise: nothing fills the company in for this code.');

        $filters = $this->entityManager->getFilters();

        if ($filters->isEnabled('company')) {
            $filters->disable('company');
        }
    }

    private function receipt(string $invoiceNumber = 'FA-2026-0001', string $externalReference = '438907'): ElectronicInvoiceReceipt
    {
        $receipt = new ElectronicInvoiceReceipt()
            ->setProvider('super_pdp')
            ->setExternalReference($externalReference)
            ->setInvoiceNumber($invoiceNumber)
            ->setSellerName('Burger Queen')
            ->setSellerIdentifier('000000002')
            ->setIssueDate(new DateTimeImmutable('2026-09-04'))
            ->setTotalAmount(BigInteger::of(5_000))
            ->setCurrencyCode('EUR');

        $receipt->setCompany($this->companyReference());

        $this->entityManager->persist($receipt);
        $this->entityManager->flush();

        return $receipt;
    }

    private function companyReference(): Company
    {
        $company = $this->entityManager->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        return $company;
    }
}
