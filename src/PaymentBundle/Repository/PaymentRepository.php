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

namespace Augias\PaymentBundle\Repository;

use Augias\ClientBundle\Entity\Client;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use Brick\Math\Exception\MathException;
use Carbon\Carbon;
use DateMalformedStringException;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use Deprecated;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function array_map;
use function array_values;

/**
 * @extends EntityRepository<Payment>
 * @see \Augias\PaymentBundle\Tests\Repository\PaymentRepositoryTest
 */
class PaymentRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    /**
     * Narrows a query to payments that actually brought money in.
     *
     * An invoice settled out of the client's credit balance produces a captured
     * payment like any other, and has to: that is how a credit note gets used
     * up, and the invoice has to be able to close. But no money arrived, so it
     * is not income — every total that answers "what came in" excludes it, and
     * the books do the same in
     * {@see \Augias\AccountingBundle\Service\LedgerFeeder::recordInvoicePayment()}.
     *
     * Deliberately not applied to {@see self::getTotalPaidForInvoice()} or to
     * the payment lists: what an invoice has been paid, and what the client can
     * see they paid, both include credit. The distinction is income, not
     * settlement.
     *
     * The join is a LEFT one and the null arm is not defensive padding: the
     * method is nullable and payments written before a method existed have
     * none, so an inner join would quietly drop them from every total.
     */
    private function onlyIncome(QueryBuilder $qb, string $alias = 'p'): void
    {
        $qb
            ->leftJoin($alias . '.method', 'incomeMethod')
            ->andWhere('incomeMethod.gatewayName IS NULL OR incomeMethod.gatewayName <> :clientCreditGateway')
            ->setParameter('clientCreditGateway', PaymentMethod::GATEWAY_CREDIT);
    }

    /**
     * What each client paid between two instants, for the revenue report.
     * Settling an invoice from a client's credit is not money coming in, and
     * is left out like everywhere else.
     *
     * @return list<array{clientId: mixed, client: string|null, currencyCode: string|null, total: mixed}>
     */
    public function getIncomeByClientBetween(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $qb = $this->createQueryBuilder('p');

        $qb->select('c.id AS clientId', 'c.name AS client', 'p.currencyCode AS currencyCode', 'SUM(p.totalAmount) AS total')
            ->innerJoin('p.client', 'c')
            ->where('p.status = :status')
            // `created`, like the dashboard's own totals: it is always set, `completed` is not.
            ->andWhere('p.created BETWEEN :from AND :to')
            ->setParameter('status', PaymentStatus::Captured->value)
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIME_IMMUTABLE)
            ->groupBy('c.id', 'c.name', 'p.currencyCode');

        $this->onlyIncome($qb);

        /** @var list<array{clientId: mixed, client: string|null, currencyCode: string|null, total: mixed}> $rows */
        $rows = $qb->getQuery()->getArrayResult();

        return $rows;
    }

    /**
     * Gets the total income that was received.
     *
     * @return BigInteger[]
     * @throws MathException
     */
    public function getTotalIncome(): array
    {
        $qb = $this->createQueryBuilder('p');

        $qb->select('SUM(p.totalAmount) as total', 'p.currencyCode')
            ->where('p.status = :status')
            ->groupBy('p.currencyCode')
            ->setParameter('status', PaymentStatus::Captured->value);

        $this->onlyIncome($qb);

        $query = $qb->getQuery();

        $results = [];

        foreach ($query->getArrayResult() as $result) {
            if (null !== $result['currencyCode'] && '' !== $result['currencyCode'] && null !== $result['total']) {
                $results[$result['currencyCode']] = BigInteger::of($result['total']);
            }
        }

        return $results;
    }

    /**
     * Returns an array of all the payments for an invoice.
     *
     * @return array<string, string|int|DateTimeInterface>
     */
    public function getPaymentsForInvoice(Invoice $invoice, ?string $orderField = null, string $sort = 'DESC'): array
    {
        $queryBuilder = $this->getPaymentQueryBuilder($orderField, $sort);

        $queryBuilder
            ->where('p.invoice = :invoice')
            ->setParameter('invoice', $invoice->getId(), UlidType::NAME);

        return $queryBuilder->getQuery()->getArrayResult();
    }

    protected function getPaymentQueryBuilder(?string $orderField = null, string $sort = 'DESC'): QueryBuilder
    {
        if (null === $orderField) {
            $orderField = 'p.created';
        }

        $queryBuilder = $this->createQueryBuilder('p');

        $queryBuilder->select(
            [
                'p.id',
                'p.totalAmount',
                'p.currencyCode',
                'p.created',
                'p.completed',
                'p.status',
                'i.id as invoice_ulid',
                'i.invoiceId as invoice',
                'm.name as method',
                'p.message',
            ]
        )
            ->join('p.method', 'm')
            ->join('p.invoice', 'i')
            ->orderBy($orderField, $sort);

        return $queryBuilder;
    }

    /**
     * Returns an array of all the payments for an invoice.
     */
    public function getTotalPaidForInvoice(Invoice $invoice): BigNumber
    {
        if (! $invoice->getId() instanceof Ulid) {
            return BigInteger::zero();
        }

        $queryBuilder = $this->createQueryBuilder('p');

        $queryBuilder
            ->select('SUM(p.totalAmount) as total')
            ->where('p.invoice = :invoice')
            ->andWhere('p.status = :status')
            ->setParameter('invoice', $invoice->getId(), UlidType::NAME)
            ->setParameter('status', PaymentStatus::Captured->value);

        $query = $queryBuilder->getQuery();

        try {
            return BigNumber::of((int) $query->getSingleScalarResult());
        } catch (NoResultException | NonUniqueResultException | MathException) {
            return BigInteger::zero();
        }
    }

    /**
     * Returns an array of all the payments for a client.
     *
     * @return array<string, string|int|DateTimeInterface>
     */
    public function getPaymentsForClient(Client $client, ?string $orderField = null, string $sort = 'DESC'): array
    {
        $queryBuilder = $this->getPaymentQueryBuilder($orderField, $sort);

        $queryBuilder
            ->where('p.client = :client')
            ->setParameter('client', $client->getId(), UlidType::NAME);

        return $queryBuilder->getQuery()->getArrayResult();
    }

    /**
     * Gets the most recent created payments.
     *
     * @return array<string, array<string|int|DateTimeInterface|BigInteger>>
     * @throws MathException
     */
    public function getRecentPayments(int $limit = 5): array
    {
        $qb = $this->getPaymentQueryBuilder();

        $qb->addSelect(
            [
                'c.name as client',
                'c.id as client_id',
            ]
        )
            ->join('p.client', 'c')
            ->setMaxResults($limit);

        return array_map(static function (array $payment): array {
            $payment['amount'] = BigInteger::of($payment['totalAmount']);

            return $payment;
        }, $qb->getQuery()->getArrayResult());
    }

    /**
     * @return array<array<int>>
     */
    #[Deprecated(message: 'Use getPaymentsByMonth instead')]
    public function getPaymentsList(?DateTime $timestamp = null): array
    {
        $queryBuilder = $this->createQueryBuilder('p');

        $queryBuilder->select('p.totalAmount', 'p.created');

        if ($timestamp instanceof DateTime) {
            $queryBuilder->andWhere('p.created >= :date')
                ->setParameter('date', $timestamp);
        }

        $queryBuilder
            ->groupBy('p.created, p.totalAmount')
            ->orderBy('p.created', 'ASC');

        $query = $queryBuilder->getQuery();

        $payments = $this->formatDate($query);

        $results = [];

        foreach ($payments as $date => $amount) {
            $results[] = [Carbon::parse($date)->getTimestamp() * 1000, $amount];
        }

        return $results;
    }

    /**
     * @return array<string, int>
     * @param Query<mixed, mixed> $query
     */
    private function formatDate(Query $query, string $dateFormat = 'Y-m-d'): array
    {
        $payments = [];

        foreach ($query->getArrayResult() as $result) {
            /** @var DateTime $created */
            $created = $result['created'];

            $date = $created->format($dateFormat);
            if (! isset($payments[$date])) {
                $payments[$date] = 0;
            }

            $payments[$date] += $result['totalAmount'];
        }

        return $payments;
    }

    /**
     * @return array<string, int>
     */
    public function getPaymentsByMonth(): array
    {
        $queryBuilder = $this->createQueryBuilder('p');

        $queryBuilder->select(
            [
                'p.totalAmount',
                'p.created',
            ]
        )
            ->where('p.created >= :date')
            ->setParameter('date', Carbon::parse('-1 Year'))
            ->groupBy('p.created, p.totalAmount')
            ->orderBy('p.created', 'ASC');

        $query = $queryBuilder->getQuery();

        return $this->formatDate($query, 'F Y');
    }

    /**
     * @param Payment[]|Collection<int, Payment> $payments
     */
    public function updatePaymentStatus(iterable $payments, PaymentStatus $status): int
    {
        foreach ($payments as $payment) {
            $payment->setStatus($status);
        }

        $this->getEntityManager()->flush();

        return count($payments);
    }

    /**
     * @param array{client?: Client, invoice?: Invoice} $parameters
     */
    public function getGridQuery(array $parameters = []): QueryBuilder
    {
        $qb = $this->createQueryBuilder('p');

        $qb->select(['p', 'c', 'i', 'm'])
            ->join('p.client', 'c')
            ->join('p.invoice', 'i')
            ->join('p.method', 'm');

        if (isset($parameters['invoice'])) {
            $qb->andWhere('p.invoice = :invoice');
            $qb->setParameter('invoice', $parameters['invoice'], UlidType::NAME);
        }

        if (isset($parameters['client'])) {
            $qb->andWhere('p.client = :client');
            $qb->setParameter('client', $parameters['client'], UlidType::NAME);
        }

        return $qb;
    }

    /**
     * @throws MathException
     */
    public function getTotalIncomeForClient(Client $client): BigInteger
    {
        $qb = $this->createQueryBuilder('p');

        $qb->select('SUM(p.totalAmount) as total', 'p.currencyCode')
            ->where('p.status = :status')
            ->andWhere('p.client = :client')
            ->groupBy('p.currencyCode')
            ->setParameter('client', $client->getId(), UlidType::NAME)
            ->setParameter('status', PaymentStatus::Captured->value);

        $this->onlyIncome($qb);

        $query = $qb->getQuery();

        $result = $query->getResult();

        if ([] === $result) {
            return BigInteger::zero();
        }

        return BigInteger::of($result[0]['total']);
    }

    /**
     * Get revenue grouped by month and currency for dashboard chart.
     *
     * @return array<string, array<non-empty-string, BigInteger>>
     * @throws DateMalformedStringException
     */
    public function getRevenueByMonthGrouped(int $months = 12): array
    {
        $qb = $this->createQueryBuilder('p');

        $qb->select('p.totalAmount', 'p.created', 'p.currencyCode')
            ->where('p.created >= :date')
            ->andWhere('p.status = :status')
            ->setParameter('date', new DateTime(sprintf('-%d months', $months)))
            ->setParameter('status', PaymentStatus::Captured->value)
            ->orderBy('p.created', 'ASC');

        $this->onlyIncome($qb);

        /** @var array<string, array<non-empty-string, BigInteger>> $results */
        $results = [];

        foreach ($qb->getQuery()->getArrayResult() as $result) {
            $currency = $result['currencyCode'];

            // Matches getTotalIncome() and getPaymentsThisMonth(): a payment without a currency
            // cannot be attributed to a currency series, and a null code would otherwise land
            // under the '' array key.
            if (null === $currency || '' === $currency) {
                continue;
            }

            /** @var DateTime $created */
            $created = $result['created'];
            $month = $created->format('Y-m');

            if (! isset($results[$month])) {
                $results[$month] = [];
            }

            if (! isset($results[$month][$currency])) {
                $results[$month][$currency] = BigInteger::zero();
            }

            $results[$month][$currency] = $results[$month][$currency]->plus(BigNumber::of($result['totalAmount']));
        }

        return $results;
    }

    /**
     * Get total payments received in the current month grouped by currency.
     *
     * @return array<string, BigInteger>
     * @throws MathException
     */
    public function getPaymentsThisMonth(): array
    {
        $startOfMonth = Carbon::parse('first day of this month midnight');
        $endOfMonth = Carbon::parse('last day of this month 23:59:59');

        $qb = $this->createQueryBuilder('p');

        $qb->select('SUM(p.totalAmount) as total', 'p.currencyCode')
            ->where('p.status = :status')
            ->andWhere('p.created >= :start')
            ->andWhere('p.created <= :end')
            ->groupBy('p.currencyCode')
            ->setParameter('status', PaymentStatus::Captured->value)
            ->setParameter('start', $startOfMonth)
            ->setParameter('end', $endOfMonth);

        $this->onlyIncome($qb);

        $results = [];
        foreach ($qb->getQuery()->getArrayResult() as $result) {
            if (null !== $result['currencyCode'] && '' !== $result['currencyCode'] && null !== $result['total']) {
                $results[$result['currencyCode']] = BigInteger::of($result['total']);
            }
        }

        return $results;
    }

    /**
     * The payments of this gateway, every company's, that may have been paid
     * without Augias knowing: those on hold, and those of the last two days
     * whose customer left without coming back, once they had an hour to.
     *
     * @return list<array{Ulid, Ulid}> the payment's id, then its company's
     */
    public function findUnsettledIds(string $factory, DateTimeImmutable $now): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.id AS id', 'c.id AS company')
            ->join('p.company', 'c')
            ->join('p.method', 'm')
            ->where('m.factoryName = :factory')
            ->andWhere('p.status = :pending OR (p.status = :new AND p.completed IS NULL AND p.created BETWEEN :from AND :to)')
            ->orderBy('p.created', 'ASC')
            ->setParameter('factory', $factory)
            ->setParameter('pending', PaymentStatus::Pending->value)
            ->setParameter('new', PaymentStatus::New->value)
            ->setParameter('from', $now->modify('-2 days'), Types::DATETIME_IMMUTABLE)
            ->setParameter('to', $now->modify('-1 hour'), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [$row['id'], $row['company']], $rows);
    }

    /**
     * The payments of this gateway, every company's, whose fee is not known
     * yet, over the last week.
     *
     * @return list<array{Ulid, Ulid}> the payment's id, then its company's
     */
    public function findIdsWithoutFee(string $factory, DateTimeImmutable $now): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('p.id AS id', 'c.id AS company')
            ->join('p.company', 'c')
            ->join('p.method', 'm')
            ->where('m.factoryName = :factory')
            ->andWhere('p.status = :captured')
            ->andWhere('p.fee IS NULL')
            ->andWhere('p.completed >= :from')
            ->orderBy('p.completed', 'ASC')
            ->setParameter('factory', $factory)
            ->setParameter('captured', PaymentStatus::Captured->value)
            ->setParameter('from', $now->modify('-7 days'), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [$row['id'], $row['company']], $rows);
    }

    /**
     * What the payments of each month brought, and what the provider kept, for
     * those whose fee is known.
     *
     * @return list<array{month: string, currency: string, paid: int, fee: int, net: int}> latest month first
     */
    public function feesByMonth(DateTimeImmutable $from): array
    {
        /** @var list<Payment> $payments */
        $payments = $this->createQueryBuilder('p')
            ->where('p.fee IS NOT NULL')
            ->andWhere('p.completed >= :from')
            ->orderBy('p.completed', 'DESC')
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $months = [];

        foreach ($payments as $payment) {
            $month = (string) $payment->getCompleted()?->format('Y-m-01');
            $currency = (string) $payment->getCurrencyCode();
            $row = $months[$month . $currency] ?? ['month' => $month, 'currency' => $currency, 'paid' => 0, 'fee' => 0, 'net' => 0];
            $row['paid'] += (int) $payment->getTotalAmount();
            $row['fee'] += (int) $payment->getFee();
            $row['net'] += $payment->getNet();
            $months[$month . $currency] = $row;
        }

        return array_values($months);
    }
}
