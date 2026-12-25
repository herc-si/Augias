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

namespace Augias\InvoiceBundle\Action;

use Augias\CoreBundle\Response\ActionUnavailableResponse;
use Augias\CoreBundle\Response\FlashResponse;
use Augias\CoreBundle\Traits\SaveableTrait;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Generator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Workflow\WorkflowInterface;

final class Transition
{
    use SaveableTrait;

    public function __construct(
        private readonly RouterInterface $router,
        private readonly WorkflowInterface $invoiceStateMachine,
    ) {
    }

    public function __invoke(Request $request, string $action, Invoice $invoice): RedirectResponse
    {
        if (! $this->invoiceStateMachine->can($invoice, $action)) {
            return new ActionUnavailableResponse($this->router->generate('_invoices_view', ['id' => $invoice->getId()]));
        }

        $marking = $this->invoiceStateMachine->apply($invoice, $action);

        $this->save($invoice);

        $route = $this->router->generate('_invoices_view', ['id' => $invoice->getId()]);

        if ($marking->has(InvoiceStatus::Archived->value)) {
            $route = $this->router->generate('_invoices_index');
        }

        return new class($action, $route) extends RedirectResponse implements FlashResponse {
            public function __construct(
                private readonly string $action,
                string $route
            ) {
                parent::__construct($route);
            }

            public function getFlash(): Generator
            {
                yield self::FLASH_SUCCESS => 'invoice.transition.action.' . $this->action;
            }
        };
    }
}
