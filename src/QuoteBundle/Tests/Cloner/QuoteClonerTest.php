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

namespace Augias\QuoteBundle\Tests\Cloner;

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Generator\BillingIdGenerator;
use Augias\CoreBundle\Generator\BillingIdGenerator\AutoIncrementIdGenerator;
use Augias\CoreBundle\Generator\NumberingLock;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\QuoteBundle\Cloner\QuoteCloner;
use Augias\QuoteBundle\Entity\Line;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Entity\Tax;
use Brick\Math\BigInteger;
use Brick\Math\Exception\MathException;
use Carbon\Carbon;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\Transition;

final class QuoteClonerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    /**
     * @throws MathException
     */
    public function testClone(): void
    {
        $client = new Client();
        $client->setName('Test Client');
        $client->setWebsite('http://example.com');
        $client->setCreated(Carbon::parse('NOW'));

        $tax = new Tax();
        $tax->setName('VAT');
        $tax->setRate(14.00);
        $tax->setType(Tax::TYPE_INCLUSIVE);

        $item = new Line();
        $lineTax = new LineTax();
        $lineTax->snapshotFrom($tax);

        $item->addTax($lineTax);
        $item->setDescription('Item Description');
        $item->setCreated(Carbon::now());
        $item->setPrice(BigInteger::of(120));
        $item->setQty(10);
        $item->setTotal(BigInteger::of(120 * 10));

        $quote = new Quote();
        $quote->setBaseTotal(BigInteger::of(123));

        $discount = new Discount();
        $discount->setType(Discount::TYPE_PERCENTAGE);
        $discount->setValue(12);

        $quote->setDiscount($discount);
        $quote->setNotes('Notes');
        $quote->setQuoteId('bar-baz-foo');
        $quote->setTax(BigInteger::of(432));
        $quote->setTerms('Terms');
        $quote->setSubject('Migration to Odoo');
        $quote->setTotal(BigInteger::of(987));
        $quote->setClient($client);
        $quote->addLine($item);

        $dispatcher = new EventDispatcher();
        $quoteStateMachine = new StateMachine(
            new Definition(
                ['new', 'draft'],
                [new Transition('new', 'new', 'draft')]
            ),
            new MethodMarkingStore(true, 'statusValue'),
            $dispatcher,
            'quote'
        );

        $config = $this->createStub(SystemConfig::class);
        $config->method('get')
            ->willReturnCallback(static fn (string $key): ?string => ['quote/id_generation/id_prefix' => 'DEV-', 'quote/id_generation/digits' => '4'][$key] ?? null);

        $quoteCloner = new QuoteCloner(
            $quoteStateMachine,
            new BillingIdGenerator(new AutoIncrementIdGenerator(self::getContainer()->get('doctrine')), $config),
            self::getContainer()->get(NumberingLock::class),
        );

        $newQuote = $quoteCloner->clone($quote);

        self::assertEquals($quote->getTotal(), $newQuote->getTotal());
        self::assertEquals($quote->getBaseTotal(), $newQuote->getBaseTotal());
        self::assertSame($quote->getDiscount(), $newQuote->getDiscount());
        self::assertSame($quote->getNotes(), $newQuote->getNotes());
        self::assertSame($quote->getTerms(), $newQuote->getTerms());
        self::assertSame('Migration to Odoo', $newQuote->getSubject());
        self::assertNotSame($quote->getQuoteId(), $newQuote->getQuoteId());
        self::assertSame('DEV-0001', $newQuote->getQuoteId());
        self::assertEquals($quote->getTax(), $newQuote->getTax());
        self::assertSame($client, $newQuote->getClient());
        self::assertSame(QuoteStatus::Draft, $newQuote->getStatus());

        self::assertNotSame($quote->getUuid(), $newQuote->getUuid());

        self::assertCount(1, $newQuote->getLines());

        $quoteItem = $newQuote->getLines();
        self::assertInstanceOf(Line::class, $quoteItem[0]);

        self::assertCount(1, $quoteItem[0]->getTaxes());
        self::assertSame('VAT', $quoteItem[0]->getTaxes()->first()->getNameSnapshot());
        self::assertSame($item->getDescription(), $quoteItem[0]->getDescription());
        self::assertInstanceOf(DateTimeImmutable::class, $quoteItem[0]->getCreated());
        self::assertEquals($item->getPrice(), $quoteItem[0]->getPrice());
        self::assertTrue($item->getQty()->isEqualTo($quoteItem[0]->getQty()));
    }
}
