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

namespace Augias\PaymentBundle\Stripe;

use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\AllocationKind;
use Augias\InvoiceBundle\Service\CreditNoteAllocator;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Brick\Math\BigInteger;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use function in_array;
use function is_array;
use function is_string;
use function min;
use function sprintf;

/**
 * Pays a credit note back on the card its invoice was paid with, then records
 * it: done at Stripe and on the credit note separately, one of the two could
 * be forgotten (Rémi, 28/12/2026).
 *
 * Stripe first, the books after: a refund Stripe turned down must not be
 * recorded. The key sent with it is worked out from the credit note, so that a
 * second try after a failure on our side finds the same refund and does not
 * make another.
 *
 * @see \Augias\PaymentBundle\Tests\Functional\StripeRefundTest
 */
final readonly class StripeRefunder
{
    /** What Augias has already given back on a payment. */
    private const string DETAIL_REFUNDED = 'stripe_refunded';

    public function __construct(
        private StripeCheckoutClient $client,
        private CreditNoteAllocator $allocator,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * The most that can go back on the card for this credit note; 0 when its
     * invoice was not paid through Stripe, or nothing is left to give back.
     */
    public function refundable(CreditNote $creditNote): int
    {
        $payment = $this->payment($creditNote);

        return $payment instanceof Payment ? min($this->left($payment), $this->owed($creditNote)) : 0;
    }

    /**
     * What is still owed on the credit note.
     */
    public function owed(CreditNote $creditNote): int
    {
        return $creditNote->isIssued() ? $this->allocator->remaining($creditNote)->toBigInteger()->toInt() : 0;
    }

    /**
     * @param int $owed what the page showed as owed: a second click finds less, and stops there
     *
     * @throws StripeRefundRefused
     */
    public function refund(CreditNote $creditNote, int $amount, int $owed): void
    {
        $this->entityManager->beginTransaction();

        try {
            $this->entityManager->lock($creditNote, LockMode::PESSIMISTIC_WRITE);
            $this->giveBack($creditNote, $amount, $owed);
            $this->entityManager->commit();
        } catch (Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }
    }

    private function giveBack(CreditNote $creditNote, int $amount, int $owed): void
    {
        $payment = $this->payment($creditNote);

        if ($this->owed($creditNote) !== $owed) {
            throw new StripeRefundRefused('changed');
        }

        if (! $payment instanceof Payment || $amount < 1 || $amount > $this->refundable($creditNote)) {
            throw new StripeRefundRefused('amount');
        }

        $keys = StripeKeys::of($payment->getMethod());
        $details = $this->details($payment);

        if (! $keys instanceof StripeKeys) {
            throw new StripeRefundRefused('failed');
        }

        try {
            $refund = $this->client->refund($keys, $details[StripeCaptureAction::DETAIL_INTENT], $amount, sprintf('augias-refund-%s-%s-%d-%d', $creditNote->getId(), $payment->getId(), $owed, $amount));
        } catch (RuntimeException $e) {
            $this->logger->warning('Stripe refused a refund.', ['exception' => $e, 'credit_note' => (string) $creditNote->getId()]);

            throw new StripeRefundRefused(match (true) {
                $e instanceof StripeApiException && in_array($e->status, [401, 403], true) => 'permission',
                $e instanceof StripeApiException && 'charge_already_refunded' === $e->errorCode => 'already',
                $e instanceof StripeApiException => 'failed',
                // No answer: it may have gone through.
                default => 'unknown',
            }, $e);
        }

        // "pending" is on its way: the account waits for money to come in.
        if (! in_array($refund['status'] ?? null, ['succeeded', 'pending'], true)) {
            throw new StripeRefundRefused('failed');
        }

        $details[self::DETAIL_REFUNDED] = (string) ($this->refunded($payment) + $amount);
        $payment->setDetails($details);

        $this->allocator->allocate(
            $creditNote,
            AllocationKind::Refund,
            BigInteger::of($amount),
            notes: is_string($refund['id'] ?? null) ? 'Stripe ' . $refund['id'] : null,
            payment: $payment,
        );
    }

    /**
     * The payment of the credited invoice with the most left to give back.
     */
    private function payment(CreditNote $creditNote): ?Payment
    {
        $invoice = $creditNote->getCreditedInvoice();
        $best = null;

        foreach ($invoice instanceof Invoice ? $invoice->getPayments() : [] as $payment) {
            if (PaymentStatus::Captured !== $payment->getStatus()
                || ! StripeKeys::of($payment->getMethod()) instanceof StripeKeys
                || ! is_string($this->details($payment)[StripeCaptureAction::DETAIL_INTENT] ?? null)
                || $this->left($payment) < 1) {
                continue;
            }

            if (! $best instanceof Payment || $this->left($payment) > $this->left($best)) {
                $best = $payment;
            }
        }

        return $best;
    }

    private function left(Payment $payment): int
    {
        return (int) $payment->getTotalAmount() - $this->refunded($payment);
    }

    private function refunded(Payment $payment): int
    {
        return (int) ($this->details($payment)[self::DETAIL_REFUNDED] ?? 0);
    }

    /**
     * @return array<string, string>
     */
    private function details(Payment $payment): array
    {
        return is_array($payment->getDetails()) ? $payment->getDetails() : [];
    }
}
