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
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Import\PdfInvoiceReader;
use Augias\BillBundle\Import\SellerAddress;
use Augias\BillBundle\Import\UnreadableInvoice;
use Augias\ClientBundle\Registry\CompanyRegistry;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\McpBundle\Assistant\AssistantClient;
use Augias\McpBundle\Entity\AssistantEvent;
use Augias\McpBundle\Enum\AssistantEventKind;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Mpdf\Mpdf;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Zenstruck\Browser\Test\HasBrowser;
use function file_put_contents;
use function json_encode;
use function sys_get_temp_dir;
use function tempnam;

/**
 * An ordinary PDF read by the assistant's model: what it says is kept only
 * when the invoice says it too.
 */
#[CoversClass(PdfInvoiceReader::class)]
#[Group('functional')]
final class PdfInvoiceReaderTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    private const string INVOICE = '<h1>Papeterie Durand &amp; Fils</h1><p>12 rue des Lilas<br>38200 Vienne<br>France</p><p>SIRET 732 829 320 00074</p><p>TVA FR44732829320</p><p>Facture n° PD-2026-118 du 3 décembre 2026</p><p>Échéance : 02/01/2027</p><p>Client 5 place du Marché, 69001 Lyon SIREN 404 833 048</p><p>Total HT 1 000,00 €</p><p>TVA 20 % 200,00 €</p><p>Total TTC 1 200,00 €</p>';

    private const array READ = [
        'supplier_name' => 'Papeterie Durand & Fils',
        'supplier_identifier' => '732 829 320 00074',
        'supplier_vat_number' => 'FR44732829320',
        'supplier_street' => '12 rue des Lilas',
        'supplier_zip' => '38200',
        'supplier_city' => 'Vienne',
        'supplier_state' => null,
        'supplier_country' => 'FR',
        'buyer_street' => '5 place du Marché',
        'buyer_identifier' => '404 833 048',
        'kind' => 'invoice',
        'number' => 'PD-2026-118',
        'credited_number' => null,
        'issue_date' => '2026-12-03',
        'due_date' => '2027-01-02',
        'currency' => 'EUR',
        'total' => '1200.00',
        'net' => '1000.00',
        'tax' => '200.00',
    ];

    public function testWhatTheInvoiceSaysIsKept(): void
    {
        $this->model([]);

        $read = $this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE));

        self::assertTrue($read->readByAssistant);
        self::assertSame('Papeterie Durand & Fils', $read->sellerName);
        self::assertSame('73282932000074', $read->sellerIdentifier);
        self::assertSame('FR44732829320', $read->sellerVatNumber);
        self::assertEquals(new SellerAddress('12 rue des Lilas', null, '38200', 'Vienne', null, 'FR'), $read->sellerAddress);
        self::assertSame('PD-2026-118', $read->number);
        self::assertSame('2026-12-03', $read->issueDate?->format('Y-m-d'));
        self::assertSame('2027-01-02', $read->dueDate?->format('Y-m-d'));
        self::assertSame('1200.00', (string) $read->total);
        self::assertSame('200.00', (string) $read->tax);
        self::assertFalse($read->isCreditNote());

        $events = $this->em->getRepository(AssistantEvent::class)->findBy(['tool' => PdfInvoiceReader::JOURNAL_NAME]);
        self::assertCount(1, $events, 'Counted as a question.');
        self::assertSame(AssistantEventKind::Question, $events[0]->getKind());
    }

    public function testWhatItDoesNotSayIsLeftOut(): void
    {
        $this->model(['number' => 'PD-999', 'due_date' => '2027-02-15', 'issue_date' => 'yesterday', 'tax' => '180.00', 'supplier_identifier' => '11122233300011', 'supplier_vat_number' => 'FR00111222333']);

        $read = $this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE));

        self::assertNull($read->number);
        self::assertNull($read->issueDate);
        self::assertNull($read->dueDate);
        self::assertNull($read->tax);
        self::assertNull($read->sellerIdentifier);
    }

    public function testAVatThatDoesNotAddUpIsLeftOut(): void
    {
        // The net amount, taken for the VAT.
        $this->model(['tax' => '1000.00']);

        self::assertNull($this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE))->tax);
    }

    public function testTheCompanysOwnNumberIsNotTheSuppliers(): void
    {
        $company = $this->companyWith(true);
        $own = new TaxIdentifier();
        $own->setCompany($company)->setLabel('SIRET')->setValue('404 833 048 00022');
        $this->em->persist($own);
        $this->em->flush();
        $this->model(['supplier_identifier' => '404833048', 'supplier_vat_number' => 'FR83404833048', 'buyer_identifier' => null]);

        self::assertNull($this->reader()->read($company, self::pdf(self::INVOICE))->sellerIdentifier);
    }

    public function testTheBuyersNumberTakenForTheSuppliersIsLeftOut(): void
    {
        $this->model(['supplier_identifier' => '404833048', 'supplier_vat_number' => null]);

        self::assertNull($this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE))->sellerIdentifier);
    }

    public function testANumberPrintedWithItsSchemeIsRead(): void
    {
        $this->model(['supplier_identifier' => '0002:732829320']);

        self::assertSame('732829320', $this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE . '<p>0002:732829320</p>'))->sellerIdentifier);
    }

    public function testTheVatNumberAloneIdentifiesTheSupplier(): void
    {
        $this->model(['supplier_identifier' => null]);

        self::assertSame('FR44732829320', $this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE))->sellerIdentifier);
    }

    public function testTheBuyersAddressTakenForTheSuppliersIsLeftOut(): void
    {
        $this->model(['supplier_street' => '5 place du Marché', 'supplier_zip' => '69001', 'supplier_city' => 'Lyon']);

        self::assertNull($this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE))->sellerAddress);
    }

    public function testAnAddressThatIsNotWrittenIsLeftOut(): void
    {
        $this->model(['supplier_street' => '1 rue Inventée', 'supplier_zip' => '3820', 'supplier_country' => 'BE']);

        self::assertEquals(new SellerAddress(null, null, null, 'Vienne', null, null), $this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE))->sellerAddress);
    }

    public function testATotalBelowZeroIsACreditNote(): void
    {
        $this->model(['total' => '-1200.00', 'net' => '-1000.00', 'tax' => '-200.00']);

        $read = $this->reader()->read($this->companyWith(true), self::pdf(self::INVOICE));

        self::assertTrue($read->isCreditNote());
        self::assertSame('1200.00', (string) $read->total);
        self::assertSame('200.00', (string) $read->tax);
    }

    public function testATotalThatIsNotWrittenStopsThere(): void
    {
        $this->model(['total' => '12000.00']);

        $this->assertUnreadable('incomplete', true, self::pdf(self::INVOICE));
    }

    public function testNothingIsSentWithTheAssistantOffNorForAScan(): void
    {
        $sent = 0;
        $this->client(new MockHttpClient(static function () use (&$sent): MockResponse {
            ++$sent;

            return new MockResponse('{}');
        }));

        $this->assertUnreadable('assistant_off', false, self::pdf(self::INVOICE));
        $this->assertUnreadable('scan', true, self::pdf('<p>p. 1</p>'));
        $this->assertUnreadable('scan', true, '%PDF-1.7 damaged');
        $this->assertUnreadable('not_facturx', true, 'a picture');
        self::assertSame(0, $sent);
    }

    public function testAServiceThatFailsIsSaidSo(): void
    {
        $this->client(new MockHttpClient(new MockResponse('{}', ['http_code' => 503])));

        $this->assertUnreadable('unavailable', true, self::pdf(self::INVOICE));
        self::assertCount(0, $this->em->getRepository(AssistantEvent::class)->findBy(['tool' => PdfInvoiceReader::JOURNAL_NAME]), 'Not counted.');
    }

    public function testThroughThePage(): void
    {
        $this->companyWith(true);
        $file = (string) tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($file, self::pdf(self::INVOICE));
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        $browser = $this->browser();
        $browser->client()->disableReboot();
        $this->model([]);
        // The register does not answer: the invoice's own address is kept.
        self::getContainer()->set(CompanyRegistry::class, new CompanyRegistry(new MockHttpClient(new MockResponse('', ['http_code' => 503])), new ArrayAdapter(), new NullLogger()));

        $browser->actingAs($user)
            ->visit('/bills/add')
            ->assertSee('An ordinary PDF is read too')
            ->attachFile('invoice', $file)
            ->click('Import')
            ->assertSuccessful()
            ->assertSee('Invoice read by the assistant')
            ->assertSee('A file is attached.');

        $bill = $this->em->getRepository(Bill::class)->findOneBy(['billNumber' => 'PD-2026-118']);
        self::assertInstanceOf(Bill::class, $bill);
        self::assertSame(BillStatus::Draft, $bill->getStatus());
        self::assertTrue($bill->getTotalAmount()->isEqualTo(120000));
        self::assertSame('Papeterie Durand & Fils', $bill->getSupplier()->getName());
        self::assertSame('application/pdf', $bill->getDocumentMimeType());
        self::assertSame('73282932000074', $bill->getSupplier()->getSiret());
        self::assertCount(1, $bill->getSupplier()->getAddresses());
    }

    private function assertUnreadable(string $reason, bool $assistant, string $content): void
    {
        try {
            $this->reader()->read($this->companyWith($assistant), $content);
            self::fail('Read.');
        } catch (UnreadableInvoice $e) {
            self::assertSame($reason, $e->reason);
        }
    }

    /**
     * @param array<string, string|null> $changes
     */
    private function model(array $changes): void
    {
        $this->client(new MockHttpClient(static fn (): JsonMockResponse => new JsonMockResponse(['choices' => [['message' => ['role' => 'assistant', 'content' => json_encode([...self::READ, ...$changes], JSON_THROW_ON_ERROR)]]]])));
    }

    private function client(MockHttpClient $http): void
    {
        self::getContainer()->set(AssistantClient::class, new AssistantClient($http, 'https://ai.example/v1', 'key', 'model'));
    }

    private function reader(): PdfInvoiceReader
    {
        $reader = self::getContainer()->get(PdfInvoiceReader::class);
        self::assertInstanceOf(PdfInvoiceReader::class, $reader);

        return $reader;
    }

    private function companyWith(bool $assistant): Company
    {
        $company = $this->em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $assistant ? $company->enableAssistant(new DateTimeImmutable(), 'owner@example.com') : $company->disableAssistant();
        $this->em->flush();

        return $company;
    }

    private static function pdf(string $html): string
    {
        $mpdf = new Mpdf(['tempDir' => sys_get_temp_dir()]);
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', 'S');
    }
}
