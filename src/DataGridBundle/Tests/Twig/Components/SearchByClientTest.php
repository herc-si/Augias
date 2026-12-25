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

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\DataGridBundle\Twig\Components\DataGrid;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Test\Factory\PaymentFactory;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A list shows the client's name on every row: typed in its search box, that
 * name has to bring the row back.
 */
final class SearchByClientTest extends LiveComponentTest
{
    public function testADocumentIsFoundByItsClient(): void
    {
        $wanted = $this->client('Résidence Barthélemy');
        $other = $this->client('Bois & Fils');

        foreach ([$wanted, $other] as $i => $client) {
            $invoice = InvoiceFactory::createOne(['company' => $this->company, 'client' => $client, 'invoiceId' => 'FACT-' . $i, 'archived' => null]);
            QuoteFactory::createOne(['company' => $this->company, 'client' => $client, 'quoteId' => 'DEV-' . $i, 'archived' => null]);
            PaymentFactory::createOne(['company' => $this->company, 'client' => $client, 'invoice' => $invoice]);
        }

        foreach (['invoice_grid', 'quote_grid', 'payments_grid'] as $grid) {
            self::assertSame(2, $this->rows($grid, ''), $grid);
            self::assertSame(1, $this->rows($grid, 'barthelemy'), $grid);
            self::assertSame(0, $this->rows($grid, 'nobody'), $grid);
        }

        self::assertSame(1, $this->rows('payments_grid', 'FACT-1'));
    }

    #[DataProvider('otherGrids')]
    public function testTheSearchIsAcceptedByEveryListNamingAClient(string $grid): void
    {
        self::assertSame(0, $this->rows($grid, 'barthelemy'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherGrids(): iterable
    {
        foreach (['recurring_invoice_grid', 'completed_recurring_invoice_grid', 'archived_recurring_invoice_grid', 'archived_invoice_grid', 'archived_quote_grid', 'credit_note_grid', 'bill_grid'] as $grid) {
            yield $grid => [$grid];
        }
    }

    private function client(string $name): Client
    {
        return ClientFactory::createOne(['name' => $name, 'company' => $this->company, 'currencyCode' => 'EUR', 'archived' => null]);
    }

    private function rows(string $grid, string $search): int
    {
        return $this->createLiveComponent(DataGrid::class, ['name' => $grid, 'search' => $search], $this->client)
            ->actingAs($this->getUser())
            ->render()
            ->crawler()
            ->filter('tr.datagrid-row')
            ->count();
    }
}
