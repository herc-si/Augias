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

namespace Augias\UserBundle\Repository;

use Augias\CoreBundle\Entity\Company;
use Augias\UserBundle\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function array_values;

/**
 * @see \Augias\UserBundle\Tests\Repository\UserRepositoryTest
 *
 * @extends \SolidWorx\Platform\PlatformBundle\Repository\UserRepository<User>
 */
class UserRepository extends \SolidWorx\Platform\PlatformBundle\Repository\UserRepository implements UserRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Every account with this address, whatever its company: the company
     * filter keeps the others out of sight, and an address taken by one of
     * them would only be found out by the database.
     *
     * @param array{email: string} $criteria
     *
     * @return list<User>
     */
    public function findByEmailInEveryCompany(array $criteria): array
    {
        $filters = $this->getEntityManager()->getFilters();
        $filtered = $filters->isEnabled('company');

        if ($filtered) {
            $filters->suspend('company');
        }

        try {
            return array_values($this->findBy($criteria, limit: 2));
        } finally {
            if ($filtered) {
                $filters->restore('company');
            }
        }
    }

    public function getUserCount(): int
    {
        $qb = $this->createQueryBuilder('u');

        $qb->select('COUNT(u.id)');

        try {
            return (int) $qb->getQuery()->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException | Exception) {
            return 0;
        }
    }

    /**
     * Counts users associated with the given company. Used by the `team_seats`
     * quota gate. Scoped explicitly via the user-companies join (not the global
     * `CompanyFilter`, since `User` participates as the *inverse* side of the
     * Many-to-Many on `Company::users`).
     */
    public function getUserCountForCompany(Company $company): int
    {
        $qb = $this->createQueryBuilder('u');

        $qb->select('COUNT(u.id)')
            ->innerJoin('u.memberships', 'm')
            ->where('m.company = :companyId')
            ->setParameter('companyId', $company->getId(), UlidType::NAME);

        try {
            return (int) $qb->getQuery()->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException | Exception) {
            return 0;
        }
    }

    /**
     * @return list<User>
     */
    public function findEnabledCreatedSince(DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.enabled = :enabled')
            ->andWhere('u.created >= :since')
            ->setParameter('enabled', true)
            ->setParameter('since', $since, Types::DATETIME_IMMUTABLE)
            ->orderBy('u.created', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function getGridQuery(): QueryBuilder
    {
        $qb = $this->createQueryBuilder('u');

        $qb->select('u.id', 'u.email', 'u.mobile', 'u.enabled', 'u.created', 'u.lastLogin')
            ->groupBy('u.id');

        return $qb;
    }

    public function getRecentlyJoinedCount(int $days = 30): int
    {
        $qb = $this->createQueryBuilder('u');
        $date = new DateTimeImmutable(sprintf('-%d days', $days));

        $qb->select('COUNT(u.id)')
            ->where('u.created >= :date')
            ->setParameter('date', $date);

        try {
            return (int) $qb->getQuery()->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException | Exception) {
            return 0;
        }
    }
}
