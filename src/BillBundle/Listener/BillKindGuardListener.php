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

namespace Augias\BillBundle\Listener;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Model\Graph;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Purchases and supplier credit notes share one workflow, not every step of
 * it: a credit note is not paid and does not fall overdue — it is used up
 * (settled) — and a purchase is not settled the way a credit note is. Once
 * a credit note was used, neither side is cancelled or edited: what was set
 * against what would no longer add up.
 *
 * @see \Augias\BillBundle\Tests\Listener\BillKindGuardListenerTest
 */
final readonly class BillKindGuardListener
{
    /**
     * @param GuardEvent<Bill> $event
     */
    #[AsEventListener('workflow.bill.guard.' . Graph::TRANSITION_PAY)]
    #[AsEventListener('workflow.bill.guard.' . Graph::TRANSITION_OVERDUE)]
    #[AsEventListener('workflow.bill.guard.' . Graph::TRANSITION_CREDIT)]
    public function purchasesOnly(GuardEvent $event): void
    {
        if ($event->getSubject()->isCreditNote()) {
            $event->addTransitionBlocker(new TransitionBlocker('A credit note is used up, not paid.', 'credit_note'));
        }
    }

    /**
     * @param GuardEvent<Bill> $event
     */
    #[AsEventListener('workflow.bill.guard.' . Graph::TRANSITION_SETTLE)]
    public function creditNotesOnly(GuardEvent $event): void
    {
        if (! $event->getSubject()->isCreditNote()) {
            $event->addTransitionBlocker(new TransitionBlocker('Only a credit note is settled.', 'not_a_credit_note'));
        }
    }

    /**
     * @param GuardEvent<Bill> $event
     */
    #[AsEventListener('workflow.bill.guard.' . Graph::TRANSITION_CANCEL)]
    #[AsEventListener('workflow.bill.guard.' . Graph::TRANSITION_EDIT)]
    public function notOnceCredited(GuardEvent $event): void
    {
        $bill = $event->getSubject();

        if (! $bill->getCreditUses()->isEmpty() || ! $bill->getCreditOffsets()->isEmpty()) {
            $event->addTransitionBlocker(new TransitionBlocker('A credit note was set against it.', 'credited'));
        }
    }
}
