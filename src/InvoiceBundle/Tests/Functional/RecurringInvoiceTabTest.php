<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\InvoiceBundle\Tests\Functional;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\CronBundle\Enum\ScheduleEndType;
use Augias\CronBundle\Enum\ScheduleRecurringType;
use Augias\InvoiceBundle\Entity\RecurringOptions;
use Augias\InvoiceBundle\Enum\RecurringInvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\RecurringInvoiceFactory;
use Carbon\CarbonImmutable;

/**
 * Recurring invoices have no sidebar entry — these tabs are the only way
 * between the two lists, so losing either one strands a whole section.
 */
final class RecurringInvoiceTabTest extends LiveComponentTest
{
    public function testTheInvoiceListLinksToTheRecurringList(): void
    {
        self::assertContains('/invoices/recurring', $this->headerLinksOf('/invoices/'));
    }

    public function testTheRecurringListLinksBackToTheInvoiceList(): void
    {
        self::assertContains('/invoices/', $this->headerLinksOf('/invoices/recurring'));
    }

    /**
     * The label of the discount took an invoice or a quote only: the page of
     * a recurring invoice with a discount could not be opened (25/12/2026).
     */
    public function testARecurringInvoiceWithADiscountOpens(): void
    {
        $discount = new Discount();
        $discount->setType(Discount::TYPE_PERCENTAGE);
        $discount->setValue(10);
        $invoice = RecurringInvoiceFactory::createOne([
            'company' => $this->company,
            'client' => ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']),
            'discount' => $discount,
        ]);

        $this->client->loginUser($this->getUser());
        $crawler = $this->client->request('GET', '/invoices/recurring/view/' . $invoice->getId());

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('10%', $crawler->filter('.totals-row-discount')->text());
    }

    /**
     * The status was compared with its text: the card never showed (28/12/2026).
     */
    public function testAnActiveRecurringInvoiceShowsItsNextDates(): void
    {
        $options = new RecurringOptions()
            ->setType(ScheduleRecurringType::MONTHLY)
            ->setDays([1])
            ->setEndType(ScheduleEndType::NEVER);
        $invoice = RecurringInvoiceFactory::createOne([
            'company' => $this->company,
            'client' => ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']),
            'status' => RecurringInvoiceStatus::Active,
            'dateStart' => CarbonImmutable::now()->subMonth(),
            'recurringOptions' => $options,
        ]);

        $this->client->loginUser($this->getUser());
        $crawler = $this->client->request('GET', '/invoices/recurring/view/' . $invoice->getId());

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(5, $crawler->filter('.occurrence-item'));
    }

    /**
     * @return list<string>
     */
    private function headerLinksOf(string $url): array
    {
        $this->client->loginUser($this->getUser());

        $crawler = $this->client->request('GET', $url);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        return $crawler->filter('.card-header a')->each(
            static fn ($node): string => (string) $node->attr('href')
        );
    }
}
