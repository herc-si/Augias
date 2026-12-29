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

namespace Augias\CoreBundle\Tests\Generator;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Generator\NumberingLock;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use function array_shift;
use function str_contains;

/**
 * Two invoices issued at the same instant: one waits for the other.
 */
#[CoversClass(NumberingLock::class)]
final class NumberingLockTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $queries = [];

    /**
     * @var list<int> what the database answers to each attempt, 1 once exhausted
     */
    private array $answers = [];

    private bool $inTransaction = false;

    private bool $managed = true;

    private EntityManagerInterface $entityManager;

    #[DataProvider('providePlatforms')]
    public function testItWaitsForTheLockAndGivesItBackOnceSaved(AbstractPlatform $platform, string $take, string $giveBack): void
    {
        $this->answers = [0, 0, 1];
        $lock = $this->lock($platform);

        $lock->hold(new Invoice());
        self::assertSame([$take, $take, $take], $this->queries);

        $lock->postFlush(new PostFlushEventArgs($this->entityManager));
        self::assertSame([$take, $take, $take, $giveBack], $this->queries);

        $lock->release();
        self::assertCount(4, $this->queries);
    }

    /**
     * @return iterable<string, array{AbstractPlatform, string, string}>
     */
    public static function providePlatforms(): iterable
    {
        yield 'PostgreSQL' => [new PostgreSQLPlatform(), 'SELECT CASE WHEN pg_try_advisory_lock(hashtextextended(?, 0)) THEN 1 ELSE 0 END', 'SELECT pg_advisory_unlock(hashtextextended(?, 0))'];
        yield 'MySQL' => [new MySQL80Platform(), 'SELECT GET_LOCK(?, 0)', 'SELECT RELEASE_LOCK(?)'];
    }

    public function testItIsKeptUntilTheDocumentIsCommitted(): void
    {
        $lock = $this->lock(new PostgreSQLPlatform());
        $lock->hold(new Invoice());

        $this->inTransaction = true;
        $lock->postFlush(new PostFlushEventArgs($this->entityManager));
        $this->inTransaction = false;
        $this->managed = false;
        $lock->postFlush(new PostFlushEventArgs($this->entityManager));
        self::assertCount(1, $this->queries, 'Neither inside a transaction, nor by a flush that did not write the document.');

        $lock->release();
        self::assertCount(2, $this->queries, 'Never past the end of the request.');
    }

    public function testTheSameSeriesIsTakenOnce(): void
    {
        $lock = $this->lock(new PostgreSQLPlatform());

        $lock->hold(new Invoice());
        $lock->hold(new Invoice());
        self::assertCount(1, $this->queries);

        $lock->hold(new Quote());
        self::assertCount(2, $this->queries, 'Quotes have a series of their own.');
    }

    public function testItGivesUpWaitingRatherThanBlock(): void
    {
        $this->answers = [0];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');

        $lock = $this->lock(new PostgreSQLPlatform(), $logger, 0);
        $lock->hold(new Invoice());
        $lock->release();

        self::assertCount(1, $this->queries);
    }

    public function testSqliteNeedsNone(): void
    {
        $this->lock(new SQLitePlatform())->hold(new Invoice());

        self::assertSame([], $this->queries);
    }

    private function lock(AbstractPlatform $platform, LoggerInterface $logger = new NullLogger(), int $wait = 10): NumberingLock
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $connection->method('isTransactionActive')->willReturnCallback(fn (): bool => $this->inTransaction);
        $connection->method('fetchOne')->willReturnCallback(function (string $sql): int {
            $this->queries[] = $sql;

            return str_contains($sql, 'unlock') || str_contains($sql, 'RELEASE') ? 1 : array_shift($this->answers) ?? 1;
        });

        $this->entityManager = $this->createStub(EntityManagerInterface::class);
        $this->entityManager->method('getConnection')->willReturn($connection);
        $this->entityManager->method('getClassMetadata')->willReturnCallback(static fn (string $class): ClassMetadata => new ClassMetadata($class));
        $this->entityManager->method('contains')->willReturnCallback(fn (): bool => $this->managed);

        return new NumberingLock($this->entityManager, new CompanySelector($this->createStub(ManagerRegistry::class)), $logger, $wait);
    }
}
