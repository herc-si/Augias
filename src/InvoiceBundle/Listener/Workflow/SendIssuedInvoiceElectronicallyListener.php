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

namespace Augias\InvoiceBundle\Listener\Workflow;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Manager\ElectronicInvoiceDelivery;
use Augias\InvoiceBundle\Model\Graph;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\UnitOfWork;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * To a business client under the e-invoicing reform, issuing an invoice is
 * depositing it on the platform: the electronic copy is the invoice, the
 * email a courtesy. So an invoice goes through the platform as soon as it is
 * issued, whichever way it was issued (the form's "Save and issue" or "Save
 * and send", the invoice page, the API, the assistant, a recurring invoice,
 * a subscription invoice), as a credit note already did
 * (SendIssuedCreditNoteElectronicallyListener).
 *
 * The workflow saves the invoice as it enters its new state
 * (WorkFlowSubscriber), so even a new invoice issued from the form is saved
 * by now; one that somehow is not is left to ElectronicInvoiceDelivery, which
 * the buttons that issue call once they have saved. A failure does not undo
 * the issue: the invoice page shows the submission and offers to send it again.
 *
 * Last of the issue listeners: the number is in place by then.
 *
 * @see \Augias\InvoiceBundle\Tests\Listener\Workflow\SendIssuedInvoiceElectronicallyListenerTest
 */
final readonly class SendIssuedInvoiceElectronicallyListener
{
    public function __construct(
        private ElectronicInvoiceDelivery $delivery,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param CompletedEvent<Invoice> $event
     */
    #[AsEventListener('workflow.invoice.completed.' . Graph::TRANSITION_ACCEPT, priority: -20)]
    public function onIssued(CompletedEvent $event): void
    {
        $invoice = $event->getSubject();

        if (! $invoice instanceof Invoice || ! $this->isSaved($invoice)) {
            return;
        }

        $this->delivery->sendIfEligible($invoice);
    }

    private function isSaved(Invoice $invoice): bool
    {
        $unitOfWork = $this->entityManager->getUnitOfWork();

        return $unitOfWork->getEntityState($invoice) === UnitOfWork::STATE_MANAGED
            && ! $unitOfWork->isScheduledForInsert($invoice);
    }
}
