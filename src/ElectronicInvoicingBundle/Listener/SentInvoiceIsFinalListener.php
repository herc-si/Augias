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

namespace Augias\ElectronicInvoicingBundle\Listener;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Model\Graph;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;
use Symfony\Contracts\Translation\TranslatorInterface;
use function in_array;

/**
 * An invoice the electronic invoicing platform took is not cancelled or
 * edited: the client has it, and it stays there whatever Augias does with
 * its own copy. A credit note, sent the same way, is what takes it back.
 *
 * The accounting regime already holds an issued invoice final
 * ({@see \Augias\AccountingBundle\Listener\Workflow\IssuedInvoiceIsFinalListener}),
 * but a company without one could cancel an invoice already delivered: on
 * the test instance, FACT-12-2026 was cancelled in Augias and still waited
 * to be paid on the client's side (01/12/2026).
 *
 * One the platform rejected never reached the client: it can be corrected.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Listener\SentInvoiceIsFinalListenerTest
 */
final readonly class SentInvoiceIsFinalListener
{
    /** Turned away by the platform itself: the client never received it. */
    private const array NOT_DELIVERED = ['fr:213', 'fr:501', 'api:rejected', 'api:invalid'];

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param GuardEvent<Invoice> $event
     */
    #[AsEventListener('workflow.invoice.guard.' . Graph::TRANSITION_CANCEL)]
    public function onGuardCancel(GuardEvent $event): void
    {
        $this->blockWhenSent($event, 'einvoicing.invoice.cancel_blocked');
    }

    /**
     * @param GuardEvent<Invoice> $event
     */
    #[AsEventListener('workflow.invoice.guard.' . Graph::TRANSITION_EDIT)]
    public function onGuardEdit(GuardEvent $event): void
    {
        $this->blockWhenSent($event, 'einvoicing.invoice.edit_blocked');
    }

    /**
     * @param GuardEvent<Invoice> $event
     */
    private function blockWhenSent(GuardEvent $event, string $messageKey): void
    {
        $invoice = $event->getSubject();

        // Already refused by the accounting regime: one message is enough.
        if ($event->isBlocked() || ! $invoice instanceof Invoice || ! $this->delivered($invoice)) {
            return;
        }

        $event->addTransitionBlocker(TransitionBlocker::createUnknown($this->translator->trans($messageKey)));
    }

    private function delivered(Invoice $invoice): bool
    {
        foreach ($invoice->getElectronicInvoiceSubmissions() as $submission) {
            if ($submission->isSuccess() && ! in_array($submission->getStatusCode(), self::NOT_DELIVERED, true)) {
                return true;
            }
        }

        return false;
    }
}
