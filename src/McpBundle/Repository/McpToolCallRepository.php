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

namespace Augias\McpBundle\Repository;

use Augias\McpBundle\Entity\McpAccessToken;
use Augias\McpBundle\Entity\McpToolCall;
use Augias\UserBundle\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function mb_substr;

/**
 * @extends EntityRepository<McpToolCall>
 */
final class McpToolCallRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, McpToolCall::class);
    }

    /**
     * Straight to the table: the tool may have failed halfway, and a flush
     * would save what it had started to change, or find the manager closed.
     */
    public function record(McpAccessToken $token, string $tool, bool $failed, DateTimeImmutable $at, ?Ulid $company = null): void
    {
        $this->getEntityManager()->getConnection()->insert(
            McpToolCall::TABLE_NAME,
            [
                'id' => new Ulid(),
                'company_id' => $company ?? $token->getCompany()->getId(),
                'user_id' => $token->getUser()->getId(),
                'application' => mb_substr($token->getOAuthClient()->getName(), 0, 191),
                'tool' => mb_substr($tool, 0, 64),
                'failed' => $failed,
                'occurred_at' => $at,
            ],
            [
                'id' => UlidType::NAME,
                'company_id' => UlidType::NAME,
                'user_id' => UlidType::NAME,
                'failed' => Types::BOOLEAN,
                'occurred_at' => Types::DATETIME_IMMUTABLE,
            ],
        );
    }

    /**
     * What this person's applications last did: in the company open, or in
     * all of theirs once the company filter is suspended.
     *
     * @return list<McpToolCall>
     */
    public function latestOf(User $user, int $limit = 50): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('co')
            ->join('c.company', 'co')
            ->andWhere('c.user = :user')
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->orderBy('c.occurredAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function purgeOlderThan(DateTimeImmutable $cutoff): int
    {
        return (int) $this->createQueryBuilder('c')
            ->delete()
            ->andWhere('c.occurredAt < :cutoff')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->execute();
    }
}
