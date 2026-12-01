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

namespace Augias\InvoiceBundle\Tests\Manager;

use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceManagerInterface;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Manager\ElectronicInvoiceDelivery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Issuing sends the invoice, then the button that issued it asks how it went:
 * the answer is the one already obtained, and a failure is not tried twice in
 * the same request (two failed deposits, two alerts).
 */
#[CoversClass(ElectronicInvoiceDelivery::class)]
final class ElectronicInvoiceDeliveryTest extends TestCase
{
    public function testAFailureIsNotTriedTwiceInTheSameRequest(): void
    {
        $failed = new ElectronicInvoiceSubmission();
        $failed->setSuccess(false);

        $manager = $this->createMock(ElectronicInvoiceManagerInterface::class);
        $manager->method('isEligible')->willReturn(true);
        $manager->expects($this->exactly(2))->method('send')->willReturn($failed);

        $delivery = new ElectronicInvoiceDelivery($manager, new NullLogger());
        $invoice = new Invoice();

        self::assertSame(['error', 'einvoicing.send.failed'], $delivery->sendIfEligible($invoice));
        self::assertSame(['error', 'einvoicing.send.failed'], $delivery->sendIfEligible($invoice));

        // A worker handles the next message with a clean slate.
        $delivery->reset();
        $delivery->sendIfEligible($invoice);
    }

    /**
     * Emailed again: the platform has it, nothing is deposited, and the flash
     * says so instead of "sent successfully" (Rémi, 01/12/2026).
     */
    public function testAnInvoiceAlreadyOnThePlatformIsNotSentAgain(): void
    {
        $manager = $this->createMock(ElectronicInvoiceManagerInterface::class);
        $manager->method('isEligible')->willReturn(true);
        $manager->method('wasAccepted')->willReturn(true);
        $manager->expects($this->never())->method('send');

        self::assertSame(['info', ElectronicInvoiceDelivery::ALREADY_DEPOSITED], new ElectronicInvoiceDelivery($manager, new NullLogger())->sendIfEligible(new Invoice()));
    }

    public function testNothingIsSentForAnIneligibleInvoice(): void
    {
        $manager = $this->createMock(ElectronicInvoiceManagerInterface::class);
        $manager->method('isEligible')->willReturn(false);
        $manager->expects($this->never())->method('send');

        self::assertNull(new ElectronicInvoiceDelivery($manager, new NullLogger())->sendIfEligible(new Invoice()));
    }
}
