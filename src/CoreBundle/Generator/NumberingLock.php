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

namespace Augias\CoreBundle\Generator;

use Augias\CoreBundle\Company\CompanySelector;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Contracts\Service\ResetInterface;
use function array_keys;
use function hash;
use function hrtime;
use function substr;
use function usleep;

/**
 * One document numbered at a time in a company's series.
 *
 * The next number is the last one plus one, and is only seen by others once
 * saved: two invoices issued at the same instant read the same last number,
 * and the second one failed on the unique constraint (29/12/2026). The lock is
 * taken before the number is read and given back once the document is saved.
 *
 * It belongs to the database session, so it holds between several application
 * servers, and disappears with the connection if the process dies. SQLite has
 * no such lock; it serves one person at a time.
 *
 * @see \Augias\CoreBundle\Tests\Generator\NumberingLockTest
 */
#[AsDoctrineListener(Events::postFlush)]
final class NumberingLock implements ResetInterface
{
    /**
     * Past this wait the number is given without the lock: the unique
     * constraint still refuses a duplicate invoice, and a slow neighbour must
     * not keep anyone from working.
     */
    private const int WAIT_SECONDS = 10;

    private const int RETRY_MICROSECONDS = 25_000;

    /**
     * @var array<string, object> the document each lock is held for, by lock name
     */
    private array $held = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CompanySelector $companySelector,
        private readonly LoggerInterface $logger,
        private readonly int $waitSeconds = self::WAIT_SECONDS,
    ) {
    }

    /**
     * Keeps the series of this kind of document, in the current company, until
     * the document is saved.
     */
    public function hold(object $document): void
    {
        // The mapped class, not that of a proxy. MySQL caps the name at 64 characters.
        $class = $this->entityManager->getClassMetadata($document::class)->getName();
        $name = 'augias_' . substr(hash('sha256', $class . '|' . $this->companySelector->getCompany()), 0, 40);

        if (isset($this->held[$name])) {
            $this->held[$name] = $document;

            return;
        }

        $connection = $this->entityManager->getConnection();
        $platform = $connection->getDatabasePlatform();

        if (! $platform instanceof PostgreSQLPlatform && ! $platform instanceof AbstractMySQLPlatform) {
            return;
        }

        $deadline = hrtime(true) + $this->waitSeconds * 1_000_000_000;

        while (! $this->tryLock($connection, $name)) {
            if (hrtime(true) >= $deadline) {
                $this->logger->warning('Numbering a document without the lock: still held by another request.', ['lock' => $name]);

                return;
            }

            usleep(self::RETRY_MICROSECONDS);
        }

        $this->held[$name] = $document;
    }

    /**
     * Saved, and seen by everyone: the next document can read the number.
     * Inside a transaction it is not yet, and a document that is not managed
     * has not been written by this flush.
     */
    public function postFlush(PostFlushEventArgs $event): void
    {
        if ($this->held === [] || $this->entityManager->getConnection()->isTransactionActive()) {
            return;
        }

        foreach ($this->held as $name => $document) {
            if ($event->getObjectManager()->contains($document)) {
                $this->unlock($name);
            }
        }
    }

    /**
     * Whatever happened to the documents, nothing is held past the request,
     * the command or the message that took the lock.
     */
    #[AsEventListener(event: KernelEvents::TERMINATE)]
    #[AsEventListener(event: ConsoleEvents::TERMINATE)]
    #[AsEventListener(event: WorkerMessageHandledEvent::class)]
    #[AsEventListener(event: WorkerMessageFailedEvent::class)]
    public function release(): void
    {
        foreach (array_keys($this->held) as $name) {
            $this->unlock($name);
        }
    }

    public function reset(): void
    {
        $this->release();
    }

    private function tryLock(Connection $connection, string $name): bool
    {
        $sql = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform
            ? 'SELECT CASE WHEN pg_try_advisory_lock(hashtextextended(?, 0)) THEN 1 ELSE 0 END'
            : 'SELECT GET_LOCK(?, 0)';

        return 1 === (int) $connection->fetchOne($sql, [$name]);
    }

    private function unlock(string $name): void
    {
        unset($this->held[$name]);

        $connection = $this->entityManager->getConnection();
        $sql = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform
            ? 'SELECT pg_advisory_unlock(hashtextextended(?, 0))'
            : 'SELECT RELEASE_LOCK(?)';

        try {
            $connection->fetchOne($sql, [$name]);
        } catch (DbalException $exception) {
            // The connection is unusable: closing it gives the lock back.
            $this->logger->warning('Numbering lock not released, closing the connection.', ['exception' => $exception]);
            $connection->close();
        }
    }
}
