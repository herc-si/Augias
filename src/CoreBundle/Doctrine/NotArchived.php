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

namespace Augias\CoreBundle\Doctrine;

use Doctrine\ORM\QueryBuilder;
use function sprintf;

/**
 * Leaves archived records out of a list, a choice or a count.
 *
 * Asked for where records are listed, never applied to every query: as a
 * global Doctrine filter, it also hid an archived client from its own
 * invoices — the link sent to the client, the payments page and the dashboard
 * answered 500 — and took archived invoices out of the sales figures
 * (trial of 27/12/2026).
 *
 * @see \Augias\CoreBundle\Tests\Functional\ArchivedRecordsTest
 */
final class NotArchived
{
    public static function in(QueryBuilder $queryBuilder, string $alias): QueryBuilder
    {
        return $queryBuilder->andWhere(sprintf('%1$s.archived IS NULL OR %1$s.archived = false', $alias));
    }

    public static function only(QueryBuilder $queryBuilder, string $alias): QueryBuilder
    {
        return $queryBuilder->andWhere(sprintf('%s.archived = true', $alias));
    }
}
