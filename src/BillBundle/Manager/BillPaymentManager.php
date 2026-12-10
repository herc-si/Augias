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

namespace Augias\BillBundle\Manager;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Entity\BillPayment;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\BillBundle\Model\Graph;
use Augias\BillBundle\Repository\BillPaymentRepository;
use Brick\Math\BigNumber;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Records money paid against a {@see Bill} and reacts to it — the
 * accounts-payable equivalent of how a captured {@see \Augias\PaymentBundle\Entity\Payment}
 * eventually drives an Invoice to {@see \Augias\InvoiceBundle\Enum\InvoiceStatus::Paid}.
 * There's no Payum capture callback to hook here, so this manager itself
 * decides when the bill is fully paid and applies the `pay` transition,
 * right after persisting the payment.
 *
 * @see \Augias\BillBundle\Tests\Manager\BillPaymentManagerTest
 */
final readonly class BillPaymentManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkflowInterface $billStateMachine,
        private BillPaymentRepository $payments,
    ) {
    }

    /**
     * What the payment form starts from, so that paying a purchase in full
     * is one click: what is still owed, on the day the invoice was received
     * (today if it is yet to come, or unknown), the way this supplier was
     * last paid, or by card, how most small purchases are paid.
     */
    public function suggest(Bill $bill): BillPayment
    {
        $today = new DateTimeImmutable('today');
        $received = $bill->getReceivedDate();

        $payment = new BillPayment();
        $payment->setAmount(BigNumber::of($bill->getBalance()->getAmount()))
            ->setCurrencyCode($bill->getCurrencyCode())
            ->setPaidDate(null !== $received && $received <= $today ? $received : $today)
            ->setMethod(($bill->hasSupplier() ? $this->payments->lastMethodFor($bill->getSupplier()) : null) ?? BillPaymentMethod::CreditCard);

        return $payment;
    }

    public function recordPayment(
        Bill $bill,
        BigNumber $amount,
        DateTimeImmutable $paidDate,
        BillPaymentMethod $method,
        ?string $reference = null,
        ?string $notes = null,
    ): BillPayment {
        if ($bill->isCreditNote()) {
            throw new InvalidArgumentException('bill.credit.error.not_paid');
        }

        $payment = new BillPayment();
        $payment->setCompany($bill->getCompany())
            ->setBill($bill)
            ->setAmount($amount)
            ->setCurrencyCode($bill->getCurrencyCode())
            ->setPaidDate($paidDate)
            ->setMethod($method)
            ->setReference($reference)
            ->setNotes($notes);

        $bill->addPayment($payment);
        $this->entityManager->persist($payment);

        if ($bill->getBalance()->isZero() && $this->billStateMachine->can($bill, Graph::TRANSITION_PAY)) {
            $this->billStateMachine->apply($bill, Graph::TRANSITION_PAY);
        }

        $this->entityManager->flush();

        return $payment;
    }
}
