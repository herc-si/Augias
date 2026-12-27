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

namespace Augias\ApiBundle\State;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Augias\CoreBundle\Doctrine\NotArchived;
use Doctrine\ORM\QueryBuilder;
use function property_exists;

/**
 * The API lists what the lists of the application do: archived records are
 * read one by one, not listed.
 */
final class ArchivedLeftOutOfCollections implements QueryCollectionExtensionInterface
{
    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (property_exists($resourceClass, 'archived')) {
            NotArchived::in($queryBuilder, $queryBuilder->getRootAliases()[0]);
        }
    }
}
