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

namespace Augias\McpBundle\Mcp\Tool;

use Brick\Math\BigDecimal;
use Doctrine\ORM\QueryBuilder;
use function array_map;
use function implode;
use function sprintf;

/**
 * How many records a list has in all, and what they come to, whatever the
 * number of rows handed over: counted on its rows, twelve draft quotes were
 * announced as nine (17/12/2026).
 *
 * @see \Augias\McpBundle\Tests\Mcp\Tool\ListTotalsTest
 */
final class ListTotals
{
    public static function count(QueryBuilder $list): int
    {
        return (int) self::whole($list)->select(sprintf('COUNT(%s)', $list->getRootAliases()[0]))->getQuery()->getSingleScalarResult();
    }

    /**
     * For documents of a client: the sums are by currency, the client's.
     *
     * @param list<string> $amounts Fields summed, in the minor unit
     *
     * @return array{total: int, totals: list<array<string, int|string>>}
     */
    public static function ofDocuments(QueryBuilder $list, array $amounts): array
    {
        $alias = $list->getRootAliases()[0];
        $rows = self::whole($list)
            ->leftJoin($alias . '.client', 'totals_client')
            ->select(sprintf('totals_client.currencyCode AS currency, COUNT(%s) AS documents', $alias))
            ->addSelect(implode(', ', array_map(static fn (string $field): string => sprintf('SUM(%1$s.%2$s) AS sum_%2$s', $alias, $field), $amounts)))
            ->groupBy('totals_client.currencyCode')
            ->orderBy('totals_client.currencyCode')
            ->getQuery()
            ->getArrayResult();

        $total = 0;
        $totals = [];

        foreach ($rows as $row) {
            $total += (int) $row['documents'];
            // Not guessed: the client may be archived, and left out of the join.
            $sums = ['currency' => (string) ($row['currency'] ?? 'unknown'), 'documents' => (int) $row['documents']];

            foreach ($amounts as $field) {
                $sums[$field] = (string) BigDecimal::of((string) ($row['sum_' . $field] ?? 0))->toBigInteger();
            }

            $totals[] = $sums;
        }

        return ['total' => $total, 'totals' => $totals];
    }

    private static function whole(QueryBuilder $list): QueryBuilder
    {
        return (clone $list)->resetDQLPart('orderBy')->setFirstResult(0)->setMaxResults(null);
    }
}
