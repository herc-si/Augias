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

namespace Augias\McpBundle\Mcp;

use function array_filter;
use function array_is_list;
use function array_values;
use function is_array;
use function json_decode;

/**
 * The JSON-RPC messages of a body: one, or a batch.
 */
final class JsonRpcMessages
{
    /**
     * @return list<array<array-key, mixed>>
     */
    public static function of(string $body): array
    {
        $parsed = json_decode($body, true);

        if (! is_array($parsed)) {
            return [];
        }

        return array_values(array_filter(array_is_list($parsed) ? $parsed : [$parsed], is_array(...)));
    }
}
