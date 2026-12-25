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

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Export\BillDocumentsProvider;
use Augias\BillBundle\Import\BillImporter;
use Augias\BillBundle\Import\FacturXReader;
use Augias\BillBundle\Import\UnreadableInvoice;
use Augias\BillBundle\Storage\BillDocuments;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\FacturXInvoiceBuilder;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteLine;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Mpdf\Mpdf;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Browser\Test\HasBrowser;
use function file_put_contents;
use function preg_replace;
use function realpath;
use function sprintf;
use function sys_get_temp_dir;
use function tempnam;

/**
 * A supplier's Factur-X read back into a bill: the figures are the
 * supplier's own, nothing is guessed, and the file is kept.
 *
 * The invoice is one Augias issues itself — a Factur-X from a real
 * generator, round-tripped.
 */
#[CoversClass(FacturXReader::class)]
#[CoversClass(BillImporter::class)]
#[CoversClass(BillDocuments::class)]
#[CoversClass(BillDocumentsProvider::class)]
#[Group('functional')]
final class FacturXImportTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    public function testAFacturXPdfBecomesADraftBillWithItsFigures(): void
    {
        $pdf = $this->facturX('FX-2026-001', 10000);

        $read = new FacturXReader()->read($pdf);
        self::assertNotNull($read);
        self::assertSame('FX-2026-001', $read->number);
        self::assertTrue($read->total->isEqualTo('100.00'));
        self::assertSame('EUR', $read->currency);

        $bill = self::getContainer()->get(BillImporter::class)->import($this->companyRef(), $pdf)->bill;

        self::assertSame(BillStatus::Draft, $bill->getStatus(), 'To be checked, as a bill typed in.');
        self::assertSame('FX-2026-001', $bill->getBillNumber());
        self::assertTrue($bill->getTotalAmount()->isEqualTo(10000), 'In cents.');
        self::assertSame('EUR', $bill->getCurrencyCode());
        self::assertTrue($bill->getSupplier()->isSupplier());
        self::assertSame('application/pdf', $bill->getDocumentMimeType());
        // With the supporting documents, on the attachments volume: not under
        // var/, which a container redeploy replaces (30/11/2026).
        self::assertStringStartsWith($this->companyRef()->getId() . '/', (string) $bill->getDocumentPath());
        self::assertStringEqualsFile(self::attachmentsDir() . '/' . $bill->getDocumentPath(), $pdf);

        $exported = [];
        foreach (self::getContainer()->get(BillDocumentsProvider::class)->attachments() as $attachment) {
            $exported[$attachment->path] = ($attachment->contents)();
        }
        self::assertSame([sprintf('bills/%s-FX-2026-001.pdf', $bill->getId()) => $pdf], $exported, 'In the company export, under bills/.');
    }

    /**
     * A supplier's credit note is imported too — it used to be refused — as a
     * credit note tied to the purchase it names (BT-25), set against it once
     * the draft is confirmed.
     */
    public function testACreditNoteIsImportedAndSetAgainstThePurchaseItNames(): void
    {
        $invoice = $this->issuedInvoice('FX-2026-002', 10000);
        $purchase = self::getContainer()->get(BillImporter::class)->import($this->companyRef(), $this->facturX('FX-2026-002', 10000, $invoice))->bill;
        self::getContainer()->get('state_machine.bill')->apply($purchase, 'confirm');

        $creditNote = new CreditNote();
        $creditNote->setCompany($this->companyRef());
        $creditNote->setClient($invoice->getClient());
        $creditNote->setCreditNoteId('AV-2026-002');
        $creditNote->setCreditedInvoice($invoice);
        $creditNote->setStatus(CreditNoteStatus::Issued);
        $creditNote->setDiscount(new Discount());
        $creditNote->addLine(new CreditNoteLine()->setDescription('Remise')->setPrice(4000)->setQty(1)->updateTotal());
        $this->em->persist($creditNote);
        $this->em->flush();

        $xml = self::getContainer()->get(FacturXInvoiceBuilder::class)->buildDocument($creditNote)->getContent();

        $imported = self::getContainer()->get(BillImporter::class)->import($this->companyRef(), $xml)->bill;

        self::assertSame(BillKind::CreditNote, $imported->getKind());
        self::assertSame($purchase, $imported->getCreditedBill());

        self::getContainer()->get('state_machine.bill')->apply($imported, 'confirm');
        $this->em->flush();

        self::assertSame('6000', $purchase->getBalance()->getAmount());
        self::assertSame(BillStatus::Settled, $imported->getStatus());
    }

    /**
     * A bill imported before 30/11/2026 points under var/bills/: still served
     * from there, and nothing outside it.
     */
    public function testAFileImportedUnderTheOldDirectoryIsStillServed(): void
    {
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertIsString($projectDir);
        $relative = 'var/bills/' . $this->companyRef()->getId()->toBase58() . '/old.pdf';
        new Filesystem()->dumpFile($projectDir . '/' . $relative, '%PDF-old');

        $bill = self::getContainer()->get(BillImporter::class)->import($this->companyRef(), $this->facturX('FX-2026-004', 1000))->bill;
        $bill->setDocumentPath($relative);

        $documents = self::getContainer()->get(BillDocuments::class);
        self::assertSame(realpath($projectDir . '/' . $relative), $documents->path($bill));

        $bill->setDocumentPath('var/bills/../../composer.json');
        self::assertNull($documents->path($bill), 'Nothing outside var/bills/.');

        new Filesystem()->remove($projectDir . '/var/bills/' . $this->companyRef()->getId()->toBase58());
    }

    public function testTheXmlOnItsOwnIsReadToo(): void
    {
        $xml = self::getContainer()->get(FacturXInvoiceBuilder::class)->buildDocument($this->issuedInvoice('FX-2026-002', 4990))->getContent();

        $read = new FacturXReader()->read($xml);

        self::assertNotNull($read);
        self::assertSame('FX-2026-002', $read->number);
        self::assertTrue($read->total->isEqualTo('49.90'));
    }

    public function testAPlainPdfIsLeftToBeTypedIn(): void
    {
        $mpdf = new Mpdf(['tempDir' => sys_get_temp_dir()]);
        $mpdf->WriteHTML('<p>Facture papier scannée</p>');
        $plain = $mpdf->Output('', 'S');

        self::assertNull(new FacturXReader()->read($plain));
        self::assertNull(new FacturXReader()->read('not a file at all'));

        $this->expectException(UnreadableInvoice::class);
        self::getContainer()->get(BillImporter::class)->import($this->companyRef(), $plain);
    }

    /**
     * Through the page: the file dropped on the new bill form opens the
     * draft, and the fiche links back to the supplier's document.
     */
    public function testThroughThePage(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'fx');
        file_put_contents($file, $this->facturX('FX-2026-003', 2500));
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        $browser = $this->browser()
            ->actingAs($user)
            ->visit('/bills/add')
            ->assertSuccessful()
            ->attachFile('invoice', $file)
            ->click('Import')
            ->assertSuccessful()
            ->assertSee('Invoice imported from its Factur-X');

        $bill = $this->em->getRepository(Bill::class)->findOneBy(['billNumber' => 'FX-2026-003']);
        self::assertInstanceOf(Bill::class, $bill);

        $browser->visit('/bills/view/' . $bill->getId())
            ->assertSeeElement('a[href="/bills/document/' . $bill->getId() . '"]')
            ->visit('/bills/document/' . $bill->getId())
            ->assertSuccessful()
            ->assertHeaderContains('Content-Type', 'application/pdf')
            ->visit('/bills/add')
            ->attachFile('invoice', $file)
            ->click('Import')
            ->assertOn('/bills/view/' . $bill->getId())
            ->assertSee('This invoice is already recorded');
    }

    /**
     * The purchase is for the whole amount: a deposit the invoice says is paid
     * is pointed out, or the supplier would be paid twice.
     */
    public function testADepositAlreadyPaidIsPointedOut(): void
    {
        $xml = self::getContainer()->get(FacturXInvoiceBuilder::class)->buildDocument($this->issuedInvoice('FX-2026-006', 10000))->getContent();
        $xml = (string) preg_replace('#<ram:DuePayableAmount>#', '<ram:TotalPrepaidAmount>30.00</ram:TotalPrepaidAmount>$0', $xml);
        $file = (string) tempnam(sys_get_temp_dir(), 'fx');
        file_put_contents($file, $xml);
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        $this->browser()
            ->actingAs($user)
            ->visit('/bills/add')
            ->attachFile('invoice', $file)
            ->click('Import')
            ->assertSuccessful()
            ->assertSee('30.00 has already been paid');
    }

    public function testTheSameInvoiceTwiceIsOnePurchase(): void
    {
        $importer = self::getContainer()->get(BillImporter::class);
        $pdf = $this->facturX('FX-2026-005', 10000);
        $first = $importer->import($this->companyRef(), $pdf);
        self::assertFalse($first->alreadyRecorded);

        // Confirmed, its amount corrected by hand, its file lost.
        $first->bill->setStatus(BillStatus::Pending)->setTotalAmount(BigInteger::of(9000))->setDocumentPath(null);
        $this->em->flush();

        $second = $importer->import($this->companyRef(), $pdf);
        self::assertTrue($second->alreadyRecorded);
        self::assertSame($first->bill, $second->bill);
        self::assertTrue($second->bill->getTotalAmount()->isEqualTo(9000));
        self::assertNotNull($path = $second->bill->getDocumentPath());

        self::assertSame($path, $importer->import($this->companyRef(), $pdf)->bill->getDocumentPath(), 'A file that is there stays.');
        self::assertSame(1, $this->em->getRepository(Bill::class)->count(['billNumber' => 'FX-2026-005']));

        // The same number another year is another invoice.
        $issued = $first->bill->getIssueDate();
        $first->bill->setIssueDate(new DateTimeImmutable('2020-01-01'));
        $this->em->flush();
        $other = $importer->import($this->companyRef(), $pdf);
        self::assertFalse($other->alreadyRecorded);

        // So is one whose purchase was cancelled.
        $first->bill->setIssueDate($issued)->setStatus(BillStatus::Cancelled);
        $other->bill->setStatus(BillStatus::Cancelled);
        $this->em->flush();
        self::assertFalse($importer->import($this->companyRef(), $pdf)->alreadyRecorded);
    }

    private function facturX(string $number, int $cents, ?Invoice $invoice = null): string
    {
        return self::getContainer()->get(FacturXInvoiceBuilder::class)->build($invoice ?? $this->issuedInvoice($number, $cents));
    }

    private function issuedInvoice(string $number, int $cents): Invoice
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'name' => 'Buyer ' . $number]);

        $invoice = new Invoice();
        $invoice->setCompany($this->companyRef());
        $invoice->setClient($client);
        $invoice->setInvoiceId($number);
        $invoice->setStatus(InvoiceStatus::Draft);

        $line = new Line()->setDescription('Consulting services')->setPrice($cents)->setQty(1);
        $line->updateTotal();
        $invoice->addLine($line);

        $this->em->persist($invoice);
        $this->em->flush();

        return $invoice;
    }

    private function companyRef(): Company
    {
        $company = $this->em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        return $company;
    }

    private static function attachmentsDir(): string
    {
        $directory = self::getContainer()->getParameter('kernel.project_dir') . '/var/cache/test/attachments';
        self::assertIsString($directory);

        return $directory;
    }
}
