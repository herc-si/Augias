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

namespace Augias\InvoiceBundle\Tests\Listener\Workflow;

use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Listener\Workflow\CreditNoteMustReferToWhatItCorrectsGuard;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

#[CoversClass(CreditNoteMustReferToWhatItCorrectsGuard::class)]
final class CreditNoteMustReferToWhatItCorrectsGuardTest extends TestCase
{
    public function testOneThatSaysNothingOfWhatItCorrectsIsNotIssued(): void
    {
        self::assertTrue($this->guard(new CreditNote())->isBlocked());
    }

    public function testAnInvoiceOrAPeriodLetsItBeIssued(): void
    {
        self::assertFalse($this->guard(new CreditNote()->setCreditedInvoice(new Invoice()))->isBlocked());
        self::assertFalse($this->guard(new CreditNote()->setCreditedPeriod(new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-12-31')))->isBlocked());
        self::assertTrue($this->guard(new CreditNote()->setCreditedPeriod(new DateTimeImmutable('2026-01-01'), null))->isBlocked());
    }

    /**
     * @return GuardEvent<CreditNote>
     */
    private function guard(CreditNote $creditNote): GuardEvent
    {
        $event = new GuardEvent($creditNote, new Marking(['draft' => 1]), new Transition('issue', 'draft', 'issued'));
        new CreditNoteMustReferToWhatItCorrectsGuard()($event);

        return $event;
    }
}
