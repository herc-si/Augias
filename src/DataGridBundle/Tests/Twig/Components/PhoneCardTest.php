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

namespace Augias\DataGridBundle\Tests\Twig\Components;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\DataGridBundle\Twig\Components\DataGrid;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * On a phone a row is a card, drawn beside the table's cells and hidden on a
 * wider screen: it must carry what the row is about, and open it.
 */
final class PhoneCardTest extends LiveComponentTest
{
    public function testAnInvoicePartlyPaidSaysWhatIsLeft(): void
    {
        $row = $this->invoiceRow(InvoiceStatus::Pending, total: 120000, balance: 50000);
        $card = $row->filter('.datagrid-card');

        self::assertSame('Bois & Fils', $card->filter('.datagrid-card-title a')->text());
        self::assertStringContainsString('/invoices/view/', (string) $card->filter('.datagrid-card-title a')->attr('href'));
        self::assertSame($card->filter('.datagrid-card-title a')->attr('href'), $row->attr('data-href'));
        self::assertMatchesRegularExpression('/1.200[.,]00/u', $card->filter('.datagrid-card-amount')->text());
        self::assertStringContainsString('FACT-7', $card->filter('.datagrid-card-details')->text());
        self::assertCount(2, $card->filter('.datagrid-card-details > span'));
        self::assertCount(1, $card->filter('.datagrid-card-status .badge'));
        self::assertMatchesRegularExpression('/500[.,]00/', $card->filter('.datagrid-card-note')->text());
    }

    public function testAPaidInvoiceHasNoDueDateAndNothingLeft(): void
    {
        $card = $this->invoiceRow(InvoiceStatus::Paid, total: 120000, balance: 0)->filter('.datagrid-card');

        self::assertCount(1, $card->filter('.datagrid-card-details > span'));
        self::assertCount(0, $card->filter('.datagrid-card-note'));
    }

    public function testResettingTheColumnsBringsBackTheOnesTheListOpensWith(): void
    {
        $component = $this->createLiveComponent(DataGrid::class, ['name' => 'invoice_grid'], $this->client)->actingAs($this->getUser());
        $opening = $this->hiddenColumns($component);

        self::assertContains('tax', $opening);

        $component->call('toggleColumn', ['field' => 'tax']);
        self::assertNotContains('tax', $this->hiddenColumns($component));

        $component->call('resetColumns');
        self::assertSame($opening, $this->hiddenColumns($component));
    }

    public function testAFilterIsNamedAndWordedAsTheListIs(): void
    {
        $crawler = $this->createLiveComponent(DataGrid::class, [
            'name' => 'invoice_grid',
            'gridFilters' => ['status' => ['pending'], 'due' => ['start' => '2026-12-01']],
        ], $this->client)->actingAs($this->getUser())->render()->crawler();

        $chips = $crawler->filter('.datagrid-active-filter');
        self::assertSame('Status Pending', $chips->eq(0)->text());
        self::assertStringStartsWith('Due Date From ', $chips->eq(1)->text());

        $first = $crawler->filter('.datagrid-filter-field .form-check')->first();
        self::assertCount(1, $first->filter('label'));
        self::assertNotSame('', trim($first->text()));
    }

    /**
     * @return list<string>
     */
    private function hiddenColumns(TestLiveComponent $component): array
    {
        $grid = $component->component();
        self::assertInstanceOf(DataGrid::class, $grid);

        return $grid->hiddenColumns;
    }

    private function invoiceRow(InvoiceStatus $status, int $total, int $balance): Crawler
    {
        $client = ClientFactory::createOne(['name' => 'Bois & Fils', 'company' => $this->company, 'currencyCode' => 'EUR', 'archived' => null]);
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'invoiceId' => 'FACT-7',
            'status' => $status,
            'due' => new DateTimeImmutable('+30 days'),
            'archived' => null,
        ]);

        $em = self::getContainer()->get(EntityManagerInterface::class);

        // Written as they are: saving works the total out from the lines, and there are none.
        $em->createQuery('UPDATE ' . Invoice::class . ' i SET i.total = :total, i.balance = :balance WHERE i.id = :id')
            ->setParameter('total', $total)
            ->setParameter('balance', $balance)
            ->setParameter('id', $invoice->getId(), UlidType::NAME)
            ->execute();
        $em->clear();

        $rendered = $this->createLiveComponent(DataGrid::class, ['name' => 'invoice_grid'], $this->client)->actingAs($this->getUser())->render();

        return $rendered->crawler()->filter('tr.datagrid-row')->first();
    }
}
