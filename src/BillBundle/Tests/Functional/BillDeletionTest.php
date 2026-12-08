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

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\BillBundle\Action\Delete;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Manager\BillDeletion;
use Augias\BillBundle\Storage\BillDocuments;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Storage\DocumentStorage;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Ulid;

/**
 * A draft nothing came of can be deleted, with its file; anything else is kept.
 */
#[CoversClass(BillDeletion::class)]
#[CoversClass(Delete::class)]
#[Group('functional')]
final class BillDeletionTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $client;

    private EntityManagerInterface $manager;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $this->client->disableReboot();

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $this->client->loginUser($user);

        $manager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        $this->manager = $manager;
    }

    public function testADraftIsDeletedWithItsFile(): void
    {
        $bill = $this->bill();
        $stored = self::getContainer()->get(DocumentStorage::class)->storeContent('%PDF-1.4', 'application/pdf', 'pdf', 'invoice.pdf', $this->companyRef());
        $bill->setDocumentPath($stored->storagePath)->setDocumentMimeType($stored->mimeType);
        $this->manager->flush();
        $id = $bill->getId();
        $file = (string) self::getContainer()->get(BillDocuments::class)->path($bill);
        self::assertFileExists($file);

        $this->client->submit($this->client->request('GET', '/bills/view/' . $id)->filter('#delete-bill-modal form')->form());

        self::assertResponseRedirects('/bills/');
        $this->manager->clear();
        self::assertNull($this->manager->find(Bill::class, $id));
        self::assertFileDoesNotExist($file);
    }

    /**
     * The page open since before the purchase was confirmed still has the
     * button: the server has the last word.
     */
    public function testAConfirmedPurchaseIsKept(): void
    {
        $bill = $this->bill();
        $id = $bill->getId();
        $form = $this->client->request('GET', '/bills/view/' . $id)->filter('#delete-bill-modal form')->form();

        $this->manager->find(Bill::class, $id)?->setStatus(BillStatus::Pending);
        $this->manager->flush();
        $this->client->submit($form);

        self::assertResponseRedirects('/bills/view/' . $id);
        $this->client->followRedirect();
        self::assertSelectorNotExists('#delete-bill-modal');
        self::assertInstanceOf(Bill::class, $this->manager->find(Bill::class, $id));
    }

    public function testADraftInTheBooksIsKept(): void
    {
        $bill = $this->bill();
        $id = $bill->getId();
        self::assertInstanceOf(Ulid::class, $id);
        self::assertTrue($this->deletion()->isPossible($bill));

        $entry = new LedgerEntry()
            ->setBook(LedgerBook::Bills)
            ->setSource(LedgerEntrySource::BillReceived)
            ->setSourceId($id)
            ->setEntryDate(new DateTimeImmutable('today'))
            ->setLabel('Received')
            ->setAmount(BigInteger::of(1200))
            ->setCurrencyCode('EUR');
        $entry->setCompany($this->companyRef());
        $this->manager->persist($entry);
        $this->manager->flush();

        self::assertFalse($this->deletion()->delete($bill));
        self::assertInstanceOf(Bill::class, $this->manager->find(Bill::class, $id));
    }

    public function testADraftReceivedElectronicallyIsKept(): void
    {
        self::assertFalse($this->deletion()->isPossible($this->bill()->setElectronicInvoiceReceipt(new ElectronicInvoiceReceipt())));
    }

    private function bill(): Bill
    {
        $bill = new Bill()
            ->setSupplier(ClientFactory::createOne(['company' => $this->company, 'isSupplier' => true]))
            ->setBillNumber('D-1')
            ->setCurrencyCode('EUR')
            ->setTotalAmount(BigInteger::of(1200));
        $bill->setCompany($this->companyRef());
        $this->manager->persist($bill);
        $this->manager->flush();

        return $bill;
    }

    private function deletion(): BillDeletion
    {
        return self::getContainer()->get(BillDeletion::class);
    }

    private function companyRef(): Company
    {
        $company = $this->manager->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        return $company;
    }
}
