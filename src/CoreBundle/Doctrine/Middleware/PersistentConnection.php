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

use const PHP_SAPI;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Exception;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use SensitiveParameter;
use function array_key_exists;
use function in_array;

/**
 * Keeps the PostgreSQL or MySQL connection open from one request to the next.
 *
 * Each request used to open its own: a new server process, then a SCRAM
 * handshake on PostgreSQL. Measured on the VPS (03/12/2026), the database
 * spent more CPU than PHP on a page that barely queries it, and that cost
 * capped the whole server. A persistent PDO connection is kept per PHP thread
 * and reused; PHP rolls back a transaction left open when a request ends.
 *
 * A kept connection may have died with the server (a restart, an upgrade):
 * PDO only notices once a query fails, which answered one 500 per PHP thread
 * after each restart. A `SELECT 1` on reuse finds it first; the failure marks
 * the handle broken, and connecting again makes PDO reset it.
 *
 * SQLite opens a file, which costs nothing, and its foreign keys pragma is
 * per connection state that must not outlive a request that switched it off.
 *
 * Web requests only. A command (worker, cron, migrations, the test suite)
 * keeps its connection for as long as it runs anyway, and a persistent one
 * would outlive close(): the test suite could no longer drop its databases
 * ("being accessed by other users").
 *
 * `?persistent=0` in AUGIAS_DATABASE_URL turns it off, e.g. behind a pooler
 * that counts connections.
 */
#[AsMiddleware(priority: 300)]
final class PersistentConnection implements Middleware
{
    public const array DRIVERS = ['pdo_pgsql', 'pdo_mysql'];

    public function __construct(
        private readonly bool $enabled = PHP_SAPI !== 'cli',
    ) {
    }

    public function wrap(Driver $driver): Driver
    {
        if (! $this->enabled) {
            return $driver;
        }

        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(
                #[SensitiveParameter]
                array $params,
            ): Connection {
                if (array_key_exists('persistent', $params) || ! in_array($params['driver'] ?? null, PersistentConnection::DRIVERS, true)) {
                    return parent::connect($params);
                }

                $params['persistent'] = true;

                // The driver may already query while connecting (the charset's
                // SET NAMES on PostgreSQL), so the connect is inside the try too.
                try {
                    $connection = parent::connect($params);
                    $connection->query('SELECT 1');

                    return $connection;
                } catch (Exception) {
                    return parent::connect($params);
                }
            }
        };
    }
}
