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

namespace Augias\BillBundle\Tests\Listener;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Entity\BillCreditAllocation;
use Augias\BillBundle\Enum\BillCreditKind;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Listener\BillKindGuardListener;
use Augias\BillBundle\Model\Graph;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Through the real workflow.
 */
#[CoversClass(BillKindGuardListener::class)]
final class BillKindGuardListenerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testACreditNoteIsNotPaidNorOverdue(): void
    {
        $creditNote = $this->bill(BillKind::CreditNote);

        self::assertFalse($this->workflow()->can($creditNote, Graph::TRANSITION_PAY));
        self::assertFalse($this->workflow()->can($creditNote, Graph::TRANSITION_OVERDUE));
        self::assertFalse($this->workflow()->can($creditNote, Graph::TRANSITION_CREDIT));
        self::assertTrue($this->workflow()->can($creditNote, Graph::TRANSITION_SETTLE));
    }

    public function testAPurchaseIsNotSettledLikeACreditNote(): void
    {
        $purchase = $this->bill(BillKind::Invoice);

        self::assertFalse($this->workflow()->can($purchase, Graph::TRANSITION_SETTLE));
        self::assertTrue($this->workflow()->can($purchase, Graph::TRANSITION_PAY));
    }

    public function testNeitherSideIsCancelledOrEditedOnceACreditNoteWasSetAgainstIt(): void
    {
        $purchase = $this->bill(BillKind::Invoice);
        $creditNote = $this->bill(BillKind::CreditNote);
        $creditNote->addCreditUse(new BillCreditAllocation()->setKind(BillCreditKind::Offset)->setAmount(100)->setBill($purchase));

        foreach ([$purchase, $creditNote] as $bill) {
            self::assertFalse($this->workflow()->can($bill, Graph::TRANSITION_CANCEL));
            self::assertFalse($this->workflow()->can($bill, Graph::TRANSITION_EDIT));
        }
    }

    private function bill(BillKind $kind): Bill
    {
        return new Bill()
            ->setCompany($this->company)
            ->setKind($kind)
            ->setStatus(BillStatus::Pending)
            ->setTotalAmount(BigInteger::of(1000))
            ->setCurrencyCode('EUR');
    }

    private function workflow(): WorkflowInterface
    {
        return self::getContainer()->get(Registry::class)->get(new Bill(), 'bill');
    }
}
