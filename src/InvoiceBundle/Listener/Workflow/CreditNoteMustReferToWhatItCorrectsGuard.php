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

use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Model\CreditNoteGraph;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * A credit note is issued only once it says what it corrects: an invoice,
 * or the period of the invoices a global rebate answers to. The form and the
 * assistant already ask for one; this holds for a draft saved before they did.
 *
 * @see \Augias\InvoiceBundle\Tests\Listener\Workflow\CreditNoteMustReferToWhatItCorrectsGuardTest
 */
final class CreditNoteMustReferToWhatItCorrectsGuard
{
    /**
     * @param GuardEvent<CreditNote> $event
     */
    #[AsEventListener('workflow.credit_note.guard.' . CreditNoteGraph::TRANSITION_ISSUE)]
    public function __invoke(GuardEvent $event): void
    {
        $creditNote = $event->getSubject();

        if ($creditNote instanceof CreditNote && ! $creditNote->refersToWhatItCorrects()) {
            $event->addTransitionBlocker(new TransitionBlocker('credit_note.period.missing', 'credit_note_refers_to_nothing'));
        }
    }
}
