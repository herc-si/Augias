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

namespace Augias\CoreBundle\Tests\Doctrine\Middleware;

use Augias\CoreBundle\Doctrine\Middleware\PersistentConnection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PersistentConnectionTest extends TestCase
{
    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('connections')]
    public function testPersistence(array $params, mixed $expected): void
    {
        $driver = $this->createStub(Driver::class);
        $received = null;
        $driver->method('connect')->willReturnCallback(function (array $params) use (&$received): Connection {
            $received = $params;

            return $this->createStub(Connection::class);
        });

        new PersistentConnection(true)->wrap($driver)->connect($params);

        self::assertIsArray($received);
        self::assertSame($expected, $received['persistent'] ?? null);
    }

    public function testConnectsAgainWhenTheKeptConnectionDied(): void
    {
        $dead = $this->createStub(Connection::class);
        $dead->method('query')->willThrowException(new class('server closed the connection unexpectedly') extends RuntimeException implements Exception {
            public function getSQLState(): string
            {
                return 'HY000';
            }
        });
        $alive = $this->createStub(Connection::class);

        $driver = $this->createStub(Driver::class);
        $driver->method('connect')->willReturnOnConsecutiveCalls($dead, $alive);

        self::assertSame($alive, new PersistentConnection(true)->wrap($driver)->connect(['driver' => 'pdo_pgsql']));
    }

    public function testCommandsKeepAPlainConnection(): void
    {
        $driver = $this->createStub(Driver::class);

        self::assertSame($driver, new PersistentConnection(false)->wrap($driver));
        self::assertSame($driver, new PersistentConnection()->wrap($driver), 'PHPUnit runs on the CLI');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, mixed}>
     */
    public static function connections(): iterable
    {
        yield 'PostgreSQL' => [['driver' => 'pdo_pgsql'], true];
        yield 'MySQL' => [['driver' => 'pdo_mysql'], true];
        yield 'SQLite keeps a connection per request' => [['driver' => 'pdo_sqlite'], null];
        yield 'turned off in the URL' => [['driver' => 'pdo_pgsql', 'persistent' => '0'], '0'];
    }
}
