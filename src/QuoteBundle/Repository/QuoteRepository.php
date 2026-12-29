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

namespace Augias\QuoteBundle\Repository;

use Augias\CoreBundle\Doctrine\NotArchived;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;

/**
 * @extends EntityRepository<Quote>
 */
class QuoteRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Quote::class);
    }

    public function getTotalQuotes(?QuoteStatus $status = null): int
    {
        $qb = NotArchived::in($this->createQueryBuilder('q'), 'q');

        $qb->select('COUNT(q.id)');

        if ($status instanceof QuoteStatus) {
            $qb->andWhere('q.status = :status')
                ->setParameter('status', $status);
        }

        $query = $qb->getQuery();

        try {
            return (int) $query->getSingleScalarResult();
        } catch (NoResultException | NonUniqueResultException) {
            return 0;
        }
    }

    /**
     * Whether a quote of the company, archived ones included, has this number.
     */
    public function isNumberTaken(string $number): bool
    {
        return $number !== '' && $this->count(['quoteId' => $number]) > 0;
    }

    /**
     * @return Quote[]
     */
    public function getRecentQuotes(int $limit = 5): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('q'), 'q');

        $qb
            ->innerJoin('q.client', 'c')
            ->orderBy('q.created', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param list<string> $ids
     */
    public function deleteQuotes(array $ids): void
    {

        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $entity = $this->find($id);
            if (! $entity instanceof Quote) {
                continue;
            }

            $em->remove($entity);
        }

        $em->flush();
    }

    /**
     * @param list<int> $ids
     */
    public function archiveQuotes(array $ids): void
    {
        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $quote = $this->find($id);

            if (! $quote instanceof Quote) {
                continue;
            }

            $quote->setArchived(true);

            $em->persist($quote);
        }

        $em->flush();
    }

    /**
     * @param list<int> $ids
     */
    public function restoreQuotes(array $ids): void
    {
        $em = $this->getEntityManager();

        foreach ($ids as $id) {
            $quote = $this->find($id);

            if (! $quote instanceof Quote) {
                continue;
            }

            $quote->setArchived(null);

            $em->persist($quote);
        }

        $em->flush();
    }

    /**
     * Get pending quotes with client information for dashboard.
     *
     * @return Quote[]
     */
    public function getPendingQuotes(int $limit = 5): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('q'), 'q');

        $qb
            ->innerJoin('q.client', 'c')
            ->addSelect('c')
            ->andWhere('q.status = :status')
            ->setParameter('status', QuoteStatus::Pending)
            ->orderBy('q.created', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get recently responded quotes (accepted or declined) for activity feed.
     *
     * @return Quote[]
     */
    public function getRecentlyRespondedQuotes(int $limit = 5): array
    {
        $qb = NotArchived::in($this->createQueryBuilder('q'), 'q');

        $qb
            ->innerJoin('q.client', 'c')
            ->addSelect('c')
            ->andWhere('q.status = :acceptedStatus OR q.status = :declinedStatus')
            ->setParameter('acceptedStatus', QuoteStatus::Accepted)
            ->setParameter('declinedStatus', QuoteStatus::Declined)
            ->orderBy('q.updated', 'DESC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }
}
