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

namespace Augias\CoreBundle\Doctrine\Middleware;

use Augias\CoreBundle\Doctrine\Function\SearchableFunction;
use Augias\CoreBundle\Search\SearchText;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Pdo\Sqlite;
use SensitiveParameter;
use SQLite3;

/**
 * Gives SQLite the function SEARCHABLE() of DQL is written with there: it
 * lower-cases ASCII only, and refuses an expression as nested as one REPLACE
 * for each accented letter ("parser stack overflow").
 *
 * @see SearchableFunction
 */
final class SqliteSearchableMiddleware implements Middleware
{
    public const string FUNCTION_NAME = 'AUGIAS_SEARCHABLE';

    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                $native = $connection->getNativeConnection();

                if ($native instanceof Sqlite || $native instanceof SQLite3) {
                    $native->createFunction(
                        SqliteSearchableMiddleware::FUNCTION_NAME,
                        static fn (string | int | float | null $text): ?string => $text === null ? null : SearchText::fold((string) $text),
                        1,
                    );
                }

                return $connection;
            }
        };
    }
}
