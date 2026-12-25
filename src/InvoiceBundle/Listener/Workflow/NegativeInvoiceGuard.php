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
use Augias\InvoiceBundle\Model\Graph;
use Augias\TaxBundle\Calculator\TaxCalculatorInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * An invoice that comes to less than nothing is not issued: money given back
 * is a credit note, which refers to the invoice it corrects. Issued, one took
 * a final number and no page could settle it (tester round, 25/12/2026).
 *
 * The total is worked out here: a new invoice has none until it is saved.
 *
 * @see \Augias\InvoiceBundle\Tests\Functional\IssuingRefusalsTest
 */
final readonly class NegativeInvoiceGuard
{
    public const string REASON = 'invoice.negative_total';

    public function __construct(
        private TaxCalculatorInterface $taxCalculator,
    ) {
    }

    /**
     * @param GuardEvent<Invoice> $event
     */
    #[AsEventListener('workflow.invoice.guard.' . Graph::TRANSITION_ACCEPT)]
    public function __invoke(GuardEvent $event): void
    {
        $invoice = $event->getSubject();

        if ($invoice instanceof Invoice && $this->refuses($invoice)) {
            $event->addTransitionBlocker(new TransitionBlocker(self::REASON, 'invoice_negative_total'));
        }
    }

    /**
     * Asked by the form too, before it saves anything: creating the invoice is
     * a transition of its own, which already stores it.
     */
    public function refuses(Invoice $invoice): bool
    {
        return $this->taxCalculator->calculate($invoice)->total->isNegative();
    }
}
