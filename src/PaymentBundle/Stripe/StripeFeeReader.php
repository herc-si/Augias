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

use Augias\CoreBundle\Company\CompanySelector;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Repository\PaymentRepository;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Uid\Ulid;
use function is_array;
use function is_int;
use function is_string;
use function strtoupper;

/**
 * Asks Stripe what it kept on each payment: 0,30 € on 3 €, which Augias showed
 * nowhere (Rémi, 28/12/2026).
 *
 * Afterwards, and not when the client comes back: Stripe may not have worked
 * the fee out yet, and a payment must never wait for it. A key that may not
 * read payments leaves it unknown.
 *
 * @see \Augias\PaymentBundle\Tests\Stripe\StripeFeeReaderTest
 */
final readonly class StripeFeeReader
{
    public function __construct(
        private PaymentRepository $payments,
        private StripeCheckoutClient $client,
        private CompanySelector $companySelector,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param int $days how far back to look
     *
     * @return int how many fees were found
     */
    public function readMissing(int $days = 7): int
    {
        $previous = $this->companySelector->getCompany();
        $this->companySelector->reset();
        $found = 0;

        try {
            foreach ($this->payments->findIdsWithoutFee(StripeGatewayFactory::NAME, CarbonImmutable::now()->subDays($days)) as [$id, $companyId]) {
                $this->entityManager->clear();
                $this->companySelector->switchCompany($companyId);
                $payment = $this->payments->find($id);

                try {
                    $found += $payment instanceof Payment && $this->read($payment) ? 1 : 0;
                } catch (RuntimeException $e) {
                    // Asked again at the next run, for a few days.
                    $this->logger->info('Stripe did not give the fee of a payment.', ['exception' => $e, 'payment' => (string) $id]);
                }
            }
        } finally {
            $this->companySelector->reset();

            if ($previous instanceof Ulid) {
                $this->companySelector->switchCompany($previous);
            }
        }

        return $found;
    }

    private function read(Payment $payment): bool
    {
        $keys = StripeKeys::of($payment->getMethod());
        $details = is_array($payment->getDetails()) ? $payment->getDetails() : [];
        $intent = $details[StripeCaptureAction::DETAIL_INTENT] ?? null;

        if (! $keys instanceof StripeKeys || ! is_string($intent)) {
            return false;
        }

        $transaction = $this->client->paymentIntent($keys, $intent)['latest_charge']['balance_transaction'] ?? null;

        // An account kept in another currency gives its fee in that one.
        if (! is_array($transaction) || ! is_int($transaction['fee'] ?? null) || strtoupper((string) ($transaction['currency'] ?? '')) !== $payment->getCurrencyCode()) {
            return false;
        }

        $payment->setFee($transaction['fee']);
        $this->entityManager->flush();

        return true;
    }
}
