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
use Augias\BillBundle\Manager\BillCreditManager;
use Augias\BillBundle\Model\Graph;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * A credit note typed in or imported is set against the purchase it corrects
 * once confirmed, as one received electronically is on arrival: a draft is
 * not yet a document in hand.
 */
final readonly class ApplyCreditNoteOnConfirmListener
{
    public function __construct(
        private BillCreditManager $credits,
    ) {
    }

    /**
     * @param CompletedEvent<Bill> $event
     */
    #[AsEventListener('workflow.bill.completed.' . Graph::TRANSITION_CONFIRM)]
    public function __invoke(CompletedEvent $event): void
    {
        $bill = $event->getSubject();

        if ($bill->isCreditNote() && $bill->getCreditedBill() instanceof Bill) {
            $this->credits->applyToCreditedBill($bill);
        }
    }
}
