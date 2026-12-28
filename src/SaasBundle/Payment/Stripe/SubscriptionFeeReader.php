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

namespace Augias\SaasBundle\Payment\Stripe;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Carbon\CarbonImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;
use function is_array;
use function is_int;
use function strtoupper;

/**
 * Asks Stripe what it kept on each subscription payment, so that the billing
 * company sees its net there too (Rémi, 28/12/2026).
 *
 * Read only, and apart from the webhook that issues the invoice: neither the
 * payment nor the invoice waits for it. A key that may not read the fee
 * leaves it unknown.
 *
 * @see \Augias\SaasBundle\Tests\Payment\Stripe\SubscriptionFeeReaderTest
 */
final readonly class SubscriptionFeeReader
{
    public function __construct(
        private StripeApi $api,
        private CompanySelector $companySelector,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        #[Autowire(env: 'AUGIAS_SAAS_BILLING_COMPANY')]
        private string $billingCompany,
    ) {
    }

    /**
     * @param int $days how far back to look
     *
     * @return int how many fees were found
     */
    public function readMissing(int $days = 7): int
    {
        if ('' === $this->billingCompany) {
            return 0;
        }

        $previous = $this->companySelector->getCompany();
        $this->companySelector->switchCompany(Ulid::fromString($this->billingCompany));
        $found = 0;

        try {
            foreach ($this->payments(CarbonImmutable::now()->subDays($days)) as $payment) {
                try {
                    $found += $this->read($payment) ? 1 : 0;
                } catch (PaymentIntegrationException $e) {
                    // Asked again at the next run, for a few days.
                    $this->logger->info('Stripe did not give the fee of a subscription payment.', ['exception' => $e, 'payment' => (string) $payment->getId()]);
                }
            }

            $this->entityManager->flush();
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
        $charge = $this->api->get('invoices/' . $payment->getReference(), ['expand' => ['charge.balance_transaction']])['charge'] ?? null;
        $transaction = is_array($charge) ? $charge['balance_transaction'] ?? null : null;

        // An account kept in another currency gives its fee in that one.
        if (! is_array($transaction) || ! is_int($transaction['fee'] ?? null) || strtoupper((string) ($transaction['currency'] ?? '')) !== $payment->getCurrencyCode()) {
            return false;
        }

        $payment->setFee($transaction['fee']);

        return true;
    }

    /**
     * @return list<Payment> recorded by the invoice issuer, their reference being Stripe's invoice
     */
    private function payments(CarbonImmutable $from): array
    {
        /** @var list<Payment> $payments */
        $payments = $this->entityManager->getRepository(Payment::class)->createQueryBuilder('p')
            ->join('p.method', 'm')
            ->where('m.factoryName = :offline')
            ->andWhere('m.gatewayName = :gateway')
            ->andWhere('p.reference LIKE :invoice')
            ->andWhere('p.status = :captured')
            ->andWhere('p.fee IS NULL')
            ->andWhere('p.completed >= :from')
            ->orderBy('p.completed', 'ASC')
            ->setParameter('offline', PaymentMethod::FACTORY_OFFLINE)
            ->setParameter('gateway', SubscriptionInvoiceIssuer::PAYMENT_GATEWAY)
            ->setParameter('invoice', 'in%')
            ->setParameter('captured', PaymentStatus::Captured->value)
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $payments;
    }
}
