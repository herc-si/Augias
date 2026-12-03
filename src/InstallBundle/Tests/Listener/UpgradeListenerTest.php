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

namespace Augias\InstallBundle\Tests\Listener;

use Augias\InstallBundle\Installer\Database\Migration;
use Augias\InstallBundle\Listener\UpgradeListener;
use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigrationsList;
use Doctrine\Migrations\Metadata\ExecutedMigrationsList;
use Doctrine\Migrations\Version\MigrationStatusCalculator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use function sys_get_temp_dir;
use function touch;
use function uniqid;

final class UpgradeListenerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/' . uniqid('migrations', true);
        new Filesystem()->mkdir($this->directory);
        touch($this->directory . '/Version1.php');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheDatabaseIsAskedOncePerSetOfMigrations(): void
    {
        $configuration = new Configuration();
        $configuration->addMigrationsDirectory('DoctrineMigrations', $this->directory);

        $calculator = $this->createMock(MigrationStatusCalculator::class);
        $calculator->expects(self::exactly(2))->method('getNewMigrations')->willReturn(new AvailableMigrationsList([]));
        $calculator->method('getExecutedUnavailableMigrations')->willReturn(new ExecutedMigrationsList([]));

        $factory = $this->createStub(DependencyFactory::class);
        $factory->method('getConfiguration')->willReturn($configuration);
        $factory->method('getMigrationStatusCalculator')->willReturn($calculator);

        $listener = new UpgradeListener('1', new Migration($factory, $this->createStub(EntityManagerInterface::class)), new ArrayAdapter());

        $listener->onKernelRequest($this->request());
        $listener->onKernelRequest($this->request());

        // An upgrade brings a new migration: checked again, once.
        touch($this->directory . '/Version2.php');
        $listener->onKernelRequest($this->request());
        $listener->onKernelRequest($this->request());
    }

    private function request(): RequestEvent
    {
        return new RequestEvent($this->createStub(HttpKernelInterface::class), new Request(), HttpKernelInterface::MAIN_REQUEST);
    }
}
