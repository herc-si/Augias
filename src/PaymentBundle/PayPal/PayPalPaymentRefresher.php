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

namespace Augias\PaymentBundle\PayPal;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Event\PaymentCompleteEvent;
use Augias\PaymentBundle\Event\PaymentEvents;
use Augias\PaymentBundle\Repository\PaymentRepository;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use function is_string;

/**
 * Asks PayPal what became of the payments it had not settled when the
 * customer came back, and settles them here.
 *
 * A company gives Augias its credentials and nothing else: PayPal has no
 * address to call back, so Augias asks.
 *
 * @see \Augias\PaymentBundle\Tests\Functional\PayPalPaymentTest
 */
final readonly class PayPalPaymentRefresher
{
    public function __construct(
        private PaymentRepository $payments,
        private PayPalClient $client,
        private CompanySelector $companySelector,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return int how many were settled, one way or the other
     */
    public function refresh(): int
    {
        $previous = $this->companySelector->getCompany();
        $this->companySelector->reset();
        $settled = 0;

        try {
            foreach ($this->payments->findUnsettledIds(PayPalGatewayFactory::NAME, CarbonImmutable::now()) as [$id, $companyId]) {
                // Its own company's methods, invoice, books and notifications.
                $this->entityManager->clear();
                $this->companySelector->switchCompany($companyId);
                $payment = $this->payments->find($id);

                try {
                    $settled += $payment instanceof Payment && $this->settle($payment) ? 1 : 0;
                } catch (PayPalException $e) {
                    // Asked again at the next run.
                    $this->logger->warning('PayPal could not be asked about a payment.', ['exception' => $e, 'payment' => (string) $id]);
                }
            }
        } finally {
            $this->companySelector->reset();

            if ($previous instanceof Ulid) {
                $this->companySelector->switchCompany($previous);
            }
        }

        return $settled;
    }

    private function settle(Payment $payment): bool
    {
        $details = PayPalOutcome::detailsOf($payment);
        $method = $payment->getMethod();
        $order = $details[PayPalOutcome::DETAIL_ORDER] ?? null;

        if (! $method instanceof PaymentMethod || ! is_string($order)) {
            return false;
        }

        $config = $method->getConfig() ?? [];
        $credentials = new PayPalCredentials((string) ($config['client_id'] ?? ''), (string) ($config['client_secret'] ?? ''), (bool) ($config['sandbox'] ?? false));
        $capture = is_string($details[PayPalOutcome::DETAIL_CAPTURE] ?? null)
            ? $this->client->capture($credentials, $details[PayPalOutcome::DETAIL_CAPTURE])
            : PayPalOutcome::captureIn($this->client->order($credentials, $order));

        if (null === $capture) {
            // Left on PayPal's page: nothing was ever asked for.
            if (PaymentStatus::Pending !== $payment->getStatus()) {
                return false;
            }

            PayPalOutcome::Failed->note($payment, 'PayPal did not take the payment.');
            $outcome = PayPalOutcome::Failed;
        } else {
            $outcome = PayPalOutcome::record($payment, $capture);
        }

        if (PayPalOutcome::Pending === $outcome) {
            $payment->setStatus(PaymentStatus::Pending);
            $this->entityManager->flush();

            return false;
        }

        $payment->setStatus(PayPalOutcome::Captured === $outcome ? PaymentStatus::Captured : PaymentStatus::Failed);
        // The day the money came in, which is what the books go by.
        $payment->setCompleted(CarbonImmutable::now());
        $this->entityManager->flush();

        if (PayPalOutcome::Captured === $outcome) {
            $this->eventDispatcher->dispatch(new PaymentCompleteEvent($payment), PaymentEvents::PAYMENT_COMPLETE);
        }

        return true;
    }
}
