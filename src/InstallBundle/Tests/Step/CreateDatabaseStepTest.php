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

namespace Augias\InstallBundle\Tests\Step;

use Augias\InstallBundle\Step\CreateDatabaseStep;
use Augias\InstallBundle\Step\InstallationStepInterface;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CreateDatabaseStep::class)]
final class CreateDatabaseStepTest extends TestCase
{
    public function testPriority(): void
    {
        self::assertSame(20, CreateDatabaseStep::priority());
    }

    public function testGetLabel(): void
    {
        self::assertSame('Creating database', CreateDatabaseStep::getLabel());
    }

    public function testADatabaseThatExistsIsFound(): void
    {
        $schemaManager = $this->createStub(AbstractSchemaManager::class);
        $schemaManager->method('introspectDatabaseNames')->willReturn([
            UnqualifiedName::unquoted('postgres'),
            UnqualifiedName::unquoted('augias'),
        ]);

        self::assertTrue(CreateDatabaseStep::databaseExists($schemaManager, 'augias'));
        self::assertFalse(CreateDatabaseStep::databaseExists($schemaManager, 'augias_test'));
    }

    /**
     * Connected to none, DBAL refuses to list the databases of MySQL and
     * MariaDB: the installation stopped before it began (27/12/2026).
     */
    public function testAServerIsReachedThroughADatabaseThatIsAlwaysThere(): void
    {
        self::assertSame('postgres', CreateDatabaseStep::maintenanceDatabase('pdo_pgsql'));
        self::assertSame('information_schema', CreateDatabaseStep::maintenanceDatabase('pdo_mysql'));
        self::assertNull(CreateDatabaseStep::maintenanceDatabase('pdo_sqlite'));
    }

    public function testStepImplementsInstallationStepInterface(): void
    {
        self::assertTrue(is_a(CreateDatabaseStep::class, InstallationStepInterface::class, true));
    }
}
