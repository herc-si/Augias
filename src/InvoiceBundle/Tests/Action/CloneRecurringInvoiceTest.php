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

namespace Augias\InvoiceBundle\Tests\Action;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Action\CloneRecurringInvoice;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\InvoiceBundle\Entity\RecurringInvoiceLine;
use Augias\InvoiceBundle\Enum\RecurringInvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\RecurringInvoiceFactory;
use Augias\TaxBundle\Entity\InvoiceTax;
use Augias\TaxBundle\Entity\Tax;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Duplicating a recurring invoice led to a page not found, and saved nothing
 * (29/12/2026).
 */
#[CoversClass(CloneRecurringInvoice::class)]
final class CloneRecurringInvoiceTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testTheCopyIsSavedAsADraftWithItsLinesAndTaxes(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $tax = new Tax()->setName('Retenue')->setRate(10)->setType(Tax::TYPE_EXCLUSIVE);
        $entityManager->persist($tax);

        $original = RecurringInvoiceFactory::createOne([
            'company' => $this->company,
            'client' => ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']),
            'status' => RecurringInvoiceStatus::Active,
            'subject' => 'Entretien mensuel',
        ]);
        $original->addLine(new RecurringInvoiceLine()->setDescription('Forfait')->setPrice(5000)->setQty(1)->setTotal(5000));
        $invoiceTax = new InvoiceTax();
        $invoiceTax->snapshotFrom($tax);
        $original->addInvoiceTax($invoiceTax);
        $entityManager->flush();

        $response = self::getContainer()->get(CloneRecurringInvoice::class)(new Request(), $original);

        $entityManager->clear();
        $copies = array_values(array_filter(
            $entityManager->getRepository(RecurringInvoice::class)->findBy(['subject' => 'Entretien mensuel']),
            static fn (RecurringInvoice $invoice): bool => ! $invoice->getId()?->equals($original->getId()),
        ));

        self::assertCount(1, $copies);
        self::assertStringEndsWith('/' . $copies[0]->getId(), $response->getTargetUrl());
        self::assertSame(RecurringInvoiceStatus::Draft, $copies[0]->getStatus());
        self::assertCount(1, $copies[0]->getLines());
        self::assertCount(1, $copies[0]->getInvoiceTaxes());
    }
}
