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

use Augias\BillBundle\Action\AttachDocument;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Storage\BillDocuments;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Entity\Company;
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
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use function base64_decode;
use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;

/**
 * The supplier's invoice, a PDF or a photo, kept with the purchase.
 */
#[CoversClass(AttachDocument::class)]
#[CoversClass(BillDocuments::class)]
#[Group('functional')]
final class BillDocumentTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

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

    public function testAFileIsAttachedWhileEnteringThePurchase(): void
    {
        $form = $this->client->request('GET', '/bills/add')->filter('form[name="bill"]')->form();
        $form['bill[newSupplierName]'] = 'Papeterie & Co';
        $form['bill[billNumber]'] = 'P-1';
        $form['bill[totalAmount]'] = '12';
        $this->choose($form, 'bill[document]', self::PDF);
        $this->client->submit($form);

        self::assertResponseRedirects();
        $bill = $this->manager->getRepository(Bill::class)->findOneBy(['billNumber' => 'P-1']);
        self::assertInstanceOf(Bill::class, $bill);
        self::assertSame('application/pdf', $bill->getDocumentMimeType());
        self::assertStringEqualsFile((string) $this->documents()->path($bill), self::PDF);
    }

    public function testAFileIsAttachedToAPaidPurchaseThenReplaced(): void
    {
        $bill = $this->bill();

        $bill = $this->attach($bill, self::PDF);
        $first = (string) $this->documents()->path($bill);

        // Both pages say the file is there; another is asked for only on request.
        foreach (['/bills/view/', '/bills/edit/'] as $page) {
            $crawler = $this->client->request('GET', $page . $bill->getId());
            self::assertResponseIsSuccessful();
            self::assertCount(1, $crawler->filter('details:not([open]) input[type="file"]'), $page);
            self::assertCount(1, $crawler->filter('input[type="file"]'), $page);
        }

        self::assertFileExists($first);

        $bill = $this->attach($bill, (string) base64_decode(self::PNG, true));
        self::assertSame('image/png', $bill->getDocumentMimeType());
        self::assertFileDoesNotExist($first);

        // The supplier's number has a slash in it.
        $this->client->request('GET', '/bills/document/' . $bill->getId());
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
    }

    public function testAnythingElseIsRefused(): void
    {
        $bill = $this->bill();

        $bill = $this->attach($bill, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        self::assertNull($bill->getDocumentPath());
        $this->client->followRedirect();
        self::assertStringContainsString('Choose a PDF or an image', (string) $this->client->getResponse()->getContent());
    }

    public function testAnInvoiceReceivedThroughThePlatformKeepsItsOriginal(): void
    {
        $receipt = new ElectronicInvoiceReceipt()->setDocumentPath('received/original.pdf');
        $bill = new Bill()->setElectronicInvoiceReceipt($receipt);

        self::assertFalse($bill->acceptsDocument());
        self::assertTrue(new Bill()->acceptsDocument());
    }

    private function attach(Bill $bill, string $content): Bill
    {
        $form = $this->client->request('GET', '/bills/view/' . $bill->getId())
            ->filter('form[action="/bills/document/' . $bill->getId() . '"]')->form();
        $this->choose($form, 'document', $content);
        $this->client->submit($form);

        self::assertResponseRedirects('/bills/view/' . $bill->getId());

        // Read again: the request leaves the entity manager empty.
        $this->manager->clear();
        $saved = $this->manager->find(Bill::class, $bill->getId());
        self::assertInstanceOf(Bill::class, $saved);

        return $saved;
    }

    private function bill(): Bill
    {
        $company = $this->manager->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        $supplier = new Client();
        $supplier->setCompany($company)->setName('Papeterie')->setIsClient(false)->setIsSupplier(true);
        $this->manager->persist($supplier);

        $bill = new Bill();
        $bill->setCompany($company)
            ->setSupplier($supplier)
            ->setBillNumber('2026/12')
            ->setStatus(BillStatus::Paid)
            ->setIssueDate(new DateTimeImmutable('2026-12-01'))
            ->setTotalAmount(BigInteger::of(1200))
            ->setCurrencyCode('EUR');
        $this->manager->persist($bill);
        $this->manager->flush();

        return $bill;
    }

    private function documents(): BillDocuments
    {
        return self::getContainer()->get(BillDocuments::class);
    }

    private function choose(Form $form, string $name, string $content): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($file, $content);

        $field = $form->get($name);
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($file);
    }
}
