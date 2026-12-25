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

namespace Augias\BillBundle\Action;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Form\Type\BillPaymentType;
use Augias\BillBundle\Manager\BillDeletion;
use Augias\BillBundle\Manager\BillPaymentManager;
use Augias\BillBundle\Repository\BillRepository;
use Money\Currency;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Form\FormFactoryInterface;

final readonly class View
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private CreditUse $creditUse,
        private BillRepository $bills,
        private BillDeletion $deletion,
        private BillPaymentManager $payments,
    ) {
    }

    /**
     * @return array{bill: Bill, twin: ?Bill, deletable: bool, payment_form: \Symfony\Component\Form\FormView, credit_form: ?\Symfony\Component\Form\FormView}
     */
    #[Template('@AugiasBill/Default/view.html.twig')]
    public function __invoke(Bill $bill): array
    {
        $paymentForm = $this->formFactory->create(BillPaymentType::class, $this->payments->suggest($bill), [
            'currency' => new Currency($bill->getCurrencyCode()),
            'action' => '',
        ]);

        return [
            'bill' => $bill,
            // Entered twice: said, not refused, a supplier may reuse a number.
            'twin' => $bill->getStatus() === BillStatus::Cancelled ? null : $this->bills->findTwin($bill),
            'deletable' => $this->deletion->isPossible($bill),
            'payment_form' => $paymentForm->createView(),
            // A credit note with something left to use: set it against a purchase, or record its refund.
            'credit_form' => $bill->isCreditNote() && BillStatus::Draft !== $bill->getStatus() && ! $bill->getBalance()->isZero() ? $this->creditUse->form($bill)->createView() : null,
        ];
    }
}
