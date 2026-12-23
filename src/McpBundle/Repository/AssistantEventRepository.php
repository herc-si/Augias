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

namespace Augias\McpBundle\Repository;

use Augias\CoreBundle\Entity\Company;
use Augias\McpBundle\Entity\AssistantEvent;
use Augias\McpBundle\Enum\AssistantEventKind;
use DateTimeImmutable;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;

/**
 * @extends EntityRepository<AssistantEvent>
 */
final class AssistantEventRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AssistantEvent::class);
    }

    /**
     * Questions the company asked, since a moment or ever: the quota's count.
     */
    public function countQuestions(Company $company, ?DateTimeImmutable $since = null): int
    {
        $query = $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.company = :company')
            ->andWhere('e.kind = :kind')
            ->setParameter('company', $company->getId(), 'ulid')
            ->setParameter('kind', AssistantEventKind::Question->value);

        if ($since instanceof DateTimeImmutable) {
            $query->andWhere('e.occurredAt >= :since')->setParameter('since', $since);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    public function purgeOlderThan(DateTimeImmutable $cutoff): int
    {
        return (int) $this->createQueryBuilder('e')
            ->delete()
            ->andWhere('e.occurredAt < :cutoff')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->execute();
    }
}
