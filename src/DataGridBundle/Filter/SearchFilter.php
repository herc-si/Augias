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

namespace Augias\DataGridBundle\Filter;

use Augias\DataGridBundle\Source\ORMSource;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use function explode;
use function in_array;
use function mb_strtolower;
use function sprintf;
use function str_contains;
use function strtr;

/**
 * @see \Augias\DataGridBundle\Tests\Filter\SearchFilterTest
 */
final readonly class SearchFilter implements FilterInterface
{
    private const array TEXT_TYPES = [Types::STRING, Types::TEXT, Types::ASCII_STRING];

    /**
     * @param string[] $searchFields
     */
    public function __construct(
        private array $searchFields
    ) {
    }

    public function filter(QueryBuilder $queryBuilder, mixed $value): void
    {
        if (! $value || $this->searchFields === []) {
            return;
        }

        $conditions = [];

        foreach ($this->searchFields as $field) {
            $path = $this->textPath($queryBuilder, $field);

            if ($path !== null) {
                $conditions[] = sprintf("LOWER(%s) LIKE :q ESCAPE '!'", $path);
            }
        }

        if ($conditions === []) {
            return;
        }

        $queryBuilder->andWhere($queryBuilder->expr()->orX(...$conditions));
        // A "%" or "_" typed in the box is a character to find, not a wildcard.
        $queryBuilder->setParameter('q', '%' . strtr(mb_strtolower((string) $value), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
    }

    /**
     * The DQL path of a field holding text, or null for any other field: PostgreSQL
     * has no LIKE for dates, numbers or booleans and refuses the whole query.
     */
    private function textPath(QueryBuilder $queryBuilder, string $field): ?string
    {
        $entityManager = $queryBuilder->getEntityManager();
        $metadata = $entityManager->getClassMetadata($queryBuilder->getRootEntities()[0]);
        $alias = ORMSource::ALIAS;

        // An embeddable's field also has a dot in its name, and needs no join.
        if (! $metadata->hasField($field) && str_contains($field, '.')) {
            [$association, $field] = explode('.', $field, 2);

            if (! $metadata->hasAssociation($association)) {
                return null;
            }

            $metadata = $entityManager->getClassMetadata($metadata->getAssociationTargetClass($association));
            $alias = $association;
        }

        if (! $metadata->hasField($field) || ! in_array($metadata->getTypeOfField($field), self::TEXT_TYPES, true)) {
            return null;
        }

        if (! in_array($alias, $queryBuilder->getAllAliases(), true)) {
            // A left join: a record without the association can still match on its own fields.
            $queryBuilder->leftJoin(ORMSource::ALIAS . '.' . $alias, $alias);
        }

        return $alias . '.' . $field;
    }
}
