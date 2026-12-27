<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\CoreBundle\Tests\Functional;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Enum\ClientStatus;
use Augias\ClientBundle\Repository\ClientRepository;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\CreditNoteLine;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Report\ClientStatement;
use Augias\InvoiceBundle\Report\RevenueByClient;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\InvoiceBundle\Test\Factory\CreditNoteFactory;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Test\Factory\PaymentFactory;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * Archiving tidies the lists and takes nothing away: the documents of an
 * archived client, and what refers to an archived invoice, still open.
 */
#[Group('functional')]
final class ArchivedRecordsTest extends WebTestCase
{
    use DoctrineTestTrait;
    use EnsureApplicationInstalled;
    use HasBrowser;

    public function testTheDocumentsOfAnArchivedClientStillOpen(): void
    {
        $client = $this->client();
        $invoice = $this->invoice($client, InvoiceStatus::Pending);
        $quote = QuoteFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => QuoteStatus::Pending, 'archived' => null, 'discount' => new Discount()]);
        PaymentFactory::createOne(['company' => $this->company, 'client' => $client, 'invoice' => $invoice, 'status' => PaymentStatus::Captured, 'currencyCode' => 'EUR', 'totalAmount' => 100]);
        $client->setArchived(true)->setStatus(ClientStatus::Archived);
        $this->em->flush();

        // What the client opens from the e-mail, signed out.
        $this->browser()->visit('/view/invoice/' . $invoice->getUuid())->assertSuccessful();
        $this->browser()->visit('/view/quote/' . $quote->getUuid())->assertSuccessful();

        $browser = $this->browser()->actingAs($this->user());

        foreach (['/dashboard', '/invoices/', '/quotes/', '/payments/', '/invoices/recurring', '/invoices/view/' . $invoice->getId(), '/quotes/view/' . $quote->getId(), '/clients/view/' . $client->getId()] as $page) {
            $browser->visit($page)->assertSuccessful();
        }

        $browser->visit('/invoices/')->assertSee('Durand Archives');
        $browser->visit('/clients/')->assertNotSee('Durand Archives');
        $browser->visit('/clients/?archived=1')->assertSee('Durand Archives');

        self::assertSame(0, $this->clients()->getTotalClients());
        self::assertSame(1, $this->clients()->getTotalClients(ClientStatus::Archived));
    }

    public function testWhatRefersToAnArchivedInvoiceStillOpens(): void
    {
        $client = $this->client();
        $invoice = $this->invoice($client, InvoiceStatus::Paid);
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'creditedInvoice' => $invoice,
            'status' => CreditNoteStatus::Issued,
            'discount' => new Discount(),
            'lines' => [new CreditNoteLine()->setDescription('Rendu')->setPrice(1000)->setQty(1)->updateTotal()],
        ]);
        $invoice->setArchived(true);
        $this->em->flush();

        $this->browser()->visit('/view/invoice/' . $invoice->getUuid())->assertSuccessful();

        $browser = $this->browser()->actingAs($this->user());
        $browser->visit('/invoices/credit-notes/view/' . $creditNote->getId())->assertSuccessful();
        $browser->visit('/invoices/view/' . $invoice->getId())->assertSuccessful();
        $browser->visit('/invoices/')->assertNotSee('FACT-ARCHIVE');
        $browser->visit('/invoices/?archived=1')->assertSee('FACT-ARCHIVE');
    }

    /**
     * Archiving from the page of an invoice changes its status, from a list it
     * does not: a paid invoice stays in the figures both ways, a draft or a
     * cancelled one never enters them.
     */
    #[DataProvider('archivedInvoices')]
    public function testArchivingChangesNoFigure(InvoiceStatus $status, bool $paid, bool $counts): void
    {
        $client = $this->client();
        $this->invoice($client, $status, $paid, archived: true);

        $container = self::getContainer();
        $year = (int) new DateTimeImmutable()->format('Y');
        $expected = $counts ? '5000' : '0';

        $report = $container->get(RevenueByClient::class)->forYear($year);
        self::assertSame($expected, (string) ($report['EUR']['invoiced'] ?? 0));

        $statement = $container->get(ClientStatement::class)->forClient($client, new DateTimeImmutable($year . '-01-01'), new DateTimeImmutable($year . '-12-31'));
        self::assertSame($expected, (string) $statement['debit']);

        self::assertSame([], $this->invoices()->getTotalOutstandingByCurrency());
    }

    /**
     * @return iterable<string, array{InvoiceStatus, bool, bool}>
     */
    public static function archivedInvoices(): iterable
    {
        yield 'a paid one, from the list' => [InvoiceStatus::Paid, true, true];
        yield 'a paid one, from its page' => [InvoiceStatus::Archived, true, true];
        yield 'one left unpaid' => [InvoiceStatus::Pending, false, true];
        yield 'a draft or a cancelled one, from its page' => [InvoiceStatus::Archived, false, false];
        yield 'a cancelled one, from the list' => [InvoiceStatus::Cancelled, false, false];
    }

    private function client(): Client
    {
        return ClientFactory::createOne(['company' => $this->company, 'name' => 'Durand Archives', 'currencyCode' => 'EUR', 'isClient' => true, 'status' => ClientStatus::Active, 'archived' => null]);
    }

    private function invoice(Client $client, InvoiceStatus $status, bool $paid = false, bool $archived = false): Invoice
    {
        return InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => $status,
            'invoiceId' => 'FACT-ARCHIVE',
            'invoiceDate' => new DateTimeImmutable('today'),
            'paidDate' => $paid ? new DateTimeImmutable('today') : null,
            'archived' => $archived ? true : null,
            'discount' => new Discount(),
            'lines' => [new Line()->setDescription('Pose')->setPrice(5000)->setQty(1)->updateTotal()],
        ]);
    }

    private function user(): User
    {
        return UserFactory::createOne(['companies' => [$this->company], 'verified' => true, 'enabled' => true]);
    }

    private function clients(): ClientRepository
    {
        return self::getContainer()->get(ClientRepository::class);
    }

    private function invoices(): InvoiceRepository
    {
        return self::getContainer()->get(InvoiceRepository::class);
    }
}
