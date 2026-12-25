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

namespace Augias\BillBundle\Tests\Action;

use Augias\BillBundle\Action\CreditUse;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * From a credit note's page: set against one of the supplier's purchases,
 * or recorded as paid back.
 */
#[CoversClass(CreditUse::class)]
final class CreditUseTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private Client $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();

        $this->client = self::createClient();
        $this->client->disableReboot();

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $this->client->loginUser($user);

        $this->entityManager = self::getContainer()->get('doctrine.orm.entity_manager');

        $supplier = ClientFactory::createOne(['company' => $this->company, 'name' => 'Tricatel', 'isClient' => false, 'isSupplier' => true]);
        self::assertInstanceOf(Client::class, $supplier);
        $this->supplier = $supplier;
    }

    public function testACreditNoteIsSetAgainstAPurchaseFromItsPage(): void
    {
        $purchase = $this->bill(BillKind::Invoice, 'FACT-1', 10000);
        $creditNote = $this->bill(BillKind::CreditNote, 'AV-1', 4000);

        $crawler = $this->client->request('GET', $this->url('_bills_view', $creditNote));
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="bill_credit_use"]')->form([
            'bill_credit_use[kind]' => 'offset',
            'bill_credit_use[bill]' => (string) $purchase->getId(),
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects($this->url('_bills_view', $creditNote));

        $this->entityManager->clear();
        $purchase = $this->entityManager->find(Bill::class, $purchase->getId());
        $creditNote = $this->entityManager->find(Bill::class, $creditNote->getId());

        self::assertSame('6000', $purchase?->getBalance()->getAmount());
        self::assertSame(BillStatus::Settled, $creditNote?->getStatus());

        $this->client->request('GET', $this->url('_bills_view', $purchase));
        self::assertSelectorTextContains('body', 'AV-1');
    }

    public function testARefundIsRecordedFromItsPage(): void
    {
        $creditNote = $this->bill(BillKind::CreditNote, 'AV-2', 4000);

        $crawler = $this->client->request('GET', $this->url('_bills_view', $creditNote));
        // No purchase of the supplier is owed on: refunded is the only choice.
        self::assertCount(1, $crawler->filter('input[name="bill_credit_use[kind]"]'));

        $form = $crawler->filter('form[name="bill_credit_use"]')->form(['bill_credit_use[kind]' => 'refund']);
        $this->client->submit($form);

        $this->entityManager->clear();
        self::assertSame(BillStatus::Settled, $this->entityManager->find(Bill::class, $creditNote->getId())?->getStatus());
    }

    /**
     * A draft counts nowhere yet: its page says so, and offers no use of it.
     */
    public function testADraftSaysItHasToBeConfirmed(): void
    {
        $creditNote = $this->bill(BillKind::CreditNote, 'AV-4', 4000);
        $creditNote->setStatus(BillStatus::Draft);
        $this->entityManager->flush();

        $this->client->request('GET', $this->url('_bills_view', $creditNote));
        self::assertSelectorTextContains('.alert-info', 'until you confirm it');
        self::assertSelectorNotExists('form[name="bill_credit_use"]');

        $this->client->request('GET', $this->url('_bills_view', $this->bill(BillKind::Invoice, 'FACT-4', 10000)));
        self::assertSelectorTextNotContains('body', 'until you confirm it');
    }

    public function testAPurchaseOffersNoCreditForm(): void
    {
        $purchase = $this->bill(BillKind::Invoice, 'FACT-3', 10000);

        $this->client->request('GET', $this->url('_bills_view', $purchase));

        self::assertSelectorNotExists('form[name="bill_credit_use"]');
    }

    private function bill(BillKind $kind, string $number, int $total): Bill
    {
        $bill = new Bill()
            ->setCompany($this->entityManager->getReference(Company::class, $this->company->getId()))
            ->setSupplier($this->entityManager->getReference(Client::class, $this->supplier->getId()))
            ->setKind($kind)
            ->setBillNumber($number)
            ->setStatus(BillStatus::Pending)
            ->setIssueDate(new DateTimeImmutable('today'))
            ->setTotalAmount(BigInteger::of($total))
            ->setCurrencyCode('EUR');

        $this->entityManager->persist($bill);
        $this->entityManager->flush();

        return $bill;
    }

    private function url(string $route, ?Bill $bill): string
    {
        return self::getContainer()->get(RouterInterface::class)->generate($route, ['id' => $bill?->getId()]);
    }
}
