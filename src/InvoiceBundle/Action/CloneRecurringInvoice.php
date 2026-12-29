<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\InvoiceBundle\Action;

use Augias\CoreBundle\Response\FlashResponse;
use Augias\InvoiceBundle\Cloner\InvoiceCloner;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\InvoiceBundle\Enum\RecurringInvoiceStatus;
use Augias\InvoiceBundle\Model\Graph;
use Generator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use function assert;

final readonly class CloneRecurringInvoice
{
    public function __construct(
        private RouterInterface $router,
        private InvoiceCloner $cloner,
        private WorkflowInterface $recurringInvoiceStateMachine,
    ) {
    }

    public function __invoke(Request $request, RecurringInvoice $invoice): RedirectResponse
    {
        $newInvoice = $this->cloner->clone($invoice);
        assert($newInvoice instanceof RecurringInvoice);

        // A draft, whatever the original is: an active copy would bill the
        // client twice. Entering the state saves it (WorkFlowSubscriber).
        $newInvoice->setStatus(RecurringInvoiceStatus::New);
        $this->recurringInvoiceStateMachine->apply($newInvoice, Graph::TRANSITION_NEW);

        $route = $this->router->generate('_invoices_view_recurring', ['id' => $newInvoice->getId()]);

        return new class($route) extends RedirectResponse implements FlashResponse {
            public function getFlash(): Generator
            {
                yield FlashResponse::FLASH_SUCCESS => 'invoice.clone.success';
            }
        };
    }
}
