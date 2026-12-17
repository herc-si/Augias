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

namespace Augias\McpBundle\Assistant;

use function array_diff_key;
use function array_filter;
use function array_flip;
use function array_is_list;
use function array_key_exists;
use function array_map;
use function array_slice;
use function count;
use function intdiv;
use function is_array;
use function is_int;
use function is_string;
use function json_encode;
use function max;
use function mb_strlen;
use function preg_replace;
use function sprintf;

/**
 * A tool's result made to fit what the model is shown. Cut in the middle of
 * its text, a list lost its count and its totals with its last rows, and the
 * model counted those it saw: the figures come first, the rows lose what a
 * list does without, and one that still does not fit says it is not whole.
 *
 * @see \Augias\McpBundle\Tests\Assistant\ResultFitterTest
 */
final class ResultFitter
{
    /** What a row of a long list does without: get_resource gives it. */
    private const array DETAILS = [
        'lines', 'invoice_taxes', 'terms', 'notes', 'discount', 'allocations', 'payments', 'credits', 'schedule',
        'base_total', 'withholding_amount', 'contacts', 'addresses',
    ];

    /**
     * @param array<array-key, mixed> $result
     * @param string|null             $page   Where the person sees the whole list
     */
    public static function encode(array $result, int $budget, ?string $page = null): string
    {
        $results = $result['results'] ?? null;

        // Fewer rows than there are, be they asked for (limit) or not.
        if (is_array($results) && array_is_list($results) && is_int($result['total'] ?? null) && count($results) < $result['total']) {
            $result = ['incomplete' => self::partial(count($results), $result['total'], $page)] + $result;
        }

        $json = self::json($result);

        if (mb_strlen($json) <= $budget) {
            return $json;
        }

        $result = self::ordered(self::light($result));
        $json = self::json($result);

        while (mb_strlen($json) > $budget) {
            $shorter = self::withoutLastRows($result, mb_strlen($json) - $budget, $page);

            if ($shorter === null) {
                break;
            }

            $result = $shorter;
            $json = self::json($result);
        }

        return $json;
    }

    /**
     * The rows of each list without their details and what is empty, and
     * their dates without the time.
     */
    private static function light(mixed $value, bool $row = false): mixed
    {
        if (! is_array($value)) {
            return $row && is_string($value) ? preg_replace('/^(\d{4}-\d\d-\d\d)T[\d:.]+(?:Z|[+-]\d\d:\d\d)$/', '$1', $value) : $value;
        }

        if (array_is_list($value)) {
            return array_map(static fn (mixed $item): mixed => self::light($item, true), $value);
        }

        if ($row) {
            $value = array_filter(array_diff_key($value, array_flip(self::DETAILS)), static fn (mixed $item): bool => $item !== null && $item !== '' && $item !== []);
        }

        return array_map(static fn (mixed $item): mixed => self::light($item, $row), $value);
    }

    /**
     * Figures first, the longest list last.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function ordered(array $value): array
    {
        if (array_is_list($value)) {
            return $value;
        }

        $longest = self::longestList($value);
        $figures = array_filter($value, static fn (mixed $item): bool => ! is_array($item));
        $others = array_map(
            static fn (mixed $item): mixed => is_array($item) ? self::ordered($item) : $item,
            array_diff_key($value, $figures, $longest === null ? [] : [$longest => true]),
        );

        return $figures + $others + ($longest === null ? [] : [$longest => $value[$longest]]);
    }

    /**
     * The longest list left shorter by what is too much, at least by a row.
     *
     * @param array<array-key, mixed> $result
     *
     * @return array<array-key, mixed>|null Null when there is no row to leave out
     */
    private static function withoutLastRows(array $result, int $excess, ?string $page): ?array
    {
        $key = self::longestList($result);
        $length = $key === null ? 0 : mb_strlen(self::json($result[$key]));

        // A longer one may be further down: by_currency → EUR → clients.
        $deeper = null;
        $deepest = $length;

        foreach ($result as $field => $item) {
            if (is_array($item) && ! array_is_list($item) && mb_strlen(self::json($item)) > $deepest) {
                $deeper = $field;
                $deepest = mb_strlen(self::json($item));
            }
        }

        if ($deeper !== null) {
            $shorter = self::withoutLastRows($result[$deeper], $excess, $page);

            if ($shorter !== null) {
                return [...$result, $deeper => $shorter];
            }
        }

        if ($key === null) {
            return null;
        }

        $rows = $result[$key];
        $had = count($rows);
        $kept = $had - max(1, intdiv($excess * $had, max(1, $length)));

        if ($kept < 1) {
            return null;
        }

        $mark = $key === 'results' ? 'incomplete' : $key . '_incomplete';
        $total = $key === 'results' ? ($result['total'] ?? max($had, (int) ($result['count'] ?? 0))) : ($result[$key . '_in_all'] ?? $had);
        $result['results' === $key ? 'total' : $key . '_in_all'] = $total;
        $result[$key] = array_slice($rows, 0, $kept);
        unset($result[$mark]);

        // Counted on what is left: said once and for all in « incomplete ».
        if ($key === 'results' && array_key_exists('count', $result)) {
            $result['count'] = $kept;
        }

        return [$mark => self::partial($kept, $total, $page)] + $result;
    }

    /**
     * @param array<array-key, mixed> $value
     */
    private static function longestList(array $value): int | string | null
    {
        $longest = null;
        $length = 0;

        foreach ($value as $key => $item) {
            if (is_array($item) && count($item) > 1 && array_is_list($item) && mb_strlen(self::json($item)) > $length) {
                $longest = $key;
                $length = mb_strlen(self::json($item));
            }
        }

        return $longest;
    }

    private static function partial(int $shown, int $total, ?string $page): string
    {
        return sprintf('Only %d of %d rows are given here: say so, and never count or add them up yourself.%s', $shown, $total, $page === null ? '' : ' The whole list: ' . $page);
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
