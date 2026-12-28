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

namespace Augias\AccountingBundle\Repository;

use Augias\AccountingBundle\Entity\BankAccount;
use Augias\AccountingBundle\Entity\BankTransaction;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\BankTransactionStatus;
use Augias\BillBundle\Entity\BillPayment;
use Augias\CoreBundle\Entity\Company;
use Augias\PaymentBundle\Entity\Payment;
use Brick\Math\BigNumber;
use DateTimeImmutable;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends EntityRepository<BankTransaction>
 */
class BankTransactionRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BankTransaction::class);
    }

    /**
     * @return list<BankTransaction> most recent first
     */
    public function findForAccount(BankAccount $account, ?BankTransactionStatus $status = null, int $limit = 200): array
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.bankAccount = :account')
            ->setParameter('account', $account->getId(), UlidType::NAME)
            ->orderBy('t.bookingDate', 'DESC')
            ->addOrderBy('t.created', 'DESC')
            ->setMaxResults($limit);

        if ($status instanceof BankTransactionStatus) {
            $qb->andWhere('t.status = :status')->setParameter('status', $status->value);
        }

        /** @var list<BankTransaction> */
        return $qb->getQuery()->getResult();
    }

    /**
     * @param list<string> $fingerprints
     *
     * @return array<string, string> the fingerprints already imported on this account, each with its line's "date|amount"
     */
    public function knownFingerprints(BankAccount $account, array $fingerprints): array
    {
        if ([] === $fingerprints) {
            return [];
        }

        /** @var list<array{fingerprint: string, bookingDate: DateTimeImmutable, amount: BigNumber}> $rows */
        $rows = $this->createQueryBuilder('t')
            ->select('t.fingerprint', 't.bookingDate', 't.amount')
            ->andWhere('t.bankAccount = :account')
            ->andWhere('t.fingerprint IN (:fingerprints)')
            ->setParameter('account', $account->getId(), UlidType::NAME)
            ->setParameter('fingerprints', $fingerprints)
            ->getQuery()
            ->getArrayResult();

        $known = [];

        foreach ($rows as $row) {
            $known[$row['fingerprint']] = $row['bookingDate']->format('Y-m-d') . '|' . $row['amount'];
        }

        return $known;
    }

    public function countUnmatched(BankAccount $account): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.bankAccount = :account')
            ->andWhere('t.status = :status')
            ->setParameter('account', $account->getId(), UlidType::NAME)
            ->setParameter('status', BankTransactionStatus::Unmatched->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The lines tied to an entry of the books, latest first: enough of them to
     * know the parties a company deals with.
     *
     * @return list<BankTransaction>
     */
    public function findFiled(Company $company, int $limit = 500): array
    {
        /** @var list<BankTransaction> */
        return $this->createQueryBuilder('t')
            ->addSelect('e')
            ->join('t.ledgerEntry', 'e')
            ->andWhere('t.company = :company')
            ->setParameter('company', $company->getId(), UlidType::NAME)
            ->orderBy('t.bookingDate', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function isLedgerEntryMatched(LedgerEntry $entry): bool
    {
        return null !== $this->findOneBy(['ledgerEntry' => $entry]);
    }

    public function isPaymentMatched(Payment $payment): bool
    {
        return null !== $this->findOneBy(['payment' => $payment]);
    }

    public function isBillPaymentMatched(BillPayment $payment): bool
    {
        return null !== $this->findOneBy(['billPayment' => $payment]);
    }
}
