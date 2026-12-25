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

namespace Augias\TaxBundle\Tests\Repository;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Entity\Tax;
use Augias\TaxBundle\Enum\TaxCategory;
use Augias\TaxBundle\Repository\TaxRepository;
use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Deleting a rate failed on every rate, used or not (25/12/2026), and meant to
 * recalculate the documents, issued ones included.
 */
#[CoversClass(TaxRepository::class)]
final class TaxRepositoryDeleteTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testADocumentKeepsTheTaxOfADeletedRate(): void
    {
        $manager = self::getContainer()->get('doctrine')->getManager();

        $tax = new Tax();
        $tax->setName('TVA 20 %')->setRate(20.0)->setType(Tax::TYPE_EXCLUSIVE)->setCategory(TaxCategory::Standard);
        $tax->setCompany($this->company);
        $manager->persist($tax);

        $line = new Line()->setDescription('Work')->setPrice(10000)->setQty(1);
        $line->addTax(new LineTax()->snapshotFrom($tax));
        $invoice = new Invoice();
        $invoice->setCompany($this->company);
        $invoice->setClient(ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'archived' => null]));
        $invoice->setInvoiceId('FACT-1')->setStatus(InvoiceStatus::Paid);
        $invoice->addLine($line);
        $manager->persist($invoice);
        $manager->flush();

        $id = $invoice->getId();
        $total = (string) $invoice->getTotal();
        $taxId = $tax->getId();
        self::getContainer()->get(TaxRepository::class)->deleteTaxRates([(string) $taxId]);
        $manager->clear();

        self::assertNull($manager->getRepository(Tax::class)->find($taxId));
        $invoice = $manager->getRepository(Invoice::class)->find($id);
        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertSame($total, (string) $invoice->getTotal());
        self::assertTrue(BigInteger::of(12000)->isEqualTo($invoice->getTotal()));
        $kept = $invoice->getLines()->first()->getTaxes()->first();
        self::assertInstanceOf(LineTax::class, $kept);
        self::assertNull($kept->getTax());
        self::assertSame('TVA 20 %', $kept->getNameSnapshot());
        self::assertEqualsWithDelta(20.0, (float) $kept->getRateSnapshot(), 0.0001);
    }
}
