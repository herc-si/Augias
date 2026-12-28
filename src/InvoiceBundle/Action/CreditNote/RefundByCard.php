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

namespace Augias\InvoiceBundle\Action\CreditNote;

use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Exception\AllocationException;
use Augias\InvoiceBundle\Form\Type\StripeRefundType;
use Augias\PaymentBundle\Stripe\StripeRefunder;
use Augias\PaymentBundle\Stripe\StripeRefundRefused;
use Brick\Math\BigNumber;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @see StripeRefunder
 */
final class RefundByCard extends AbstractController
{
    public function __construct(
        private readonly StripeRefunder $refunder,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, CreditNote $creditNote): Response
    {
        $form = $this->createForm(StripeRefundType::class, null, ['currency' => $creditNote->getClient()->getCurrency()]);
        $form->handleRequest($request);
        $amount = $form->isSubmitted() ? $form->get('amount')->getData() : null;

        if (! $form->isSubmitted() || ! $form->isValid() || ! $amount instanceof BigNumber) {
            $this->addFlash('danger', 'credit_note.allocation.invalid');
        } else {
            try {
                $this->refunder->refund($creditNote, $amount->toBigInteger()->toInt(), (int) $form->get('owed')->getData());
                $this->addFlash('success', 'credit_note.stripe_refund.done');
            } catch (StripeRefundRefused | AllocationException $refused) {
                $this->addFlash('danger', $refused->trans($this->translator));
            }
        }

        return $this->redirectToRoute('_credit_notes_view', ['id' => $creditNote->getId()]);
    }
}
