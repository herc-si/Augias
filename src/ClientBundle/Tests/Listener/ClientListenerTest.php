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

namespace Augias\ClientBundle\Tests\Listener;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Listener\ClientListener;
use Augias\ClientBundle\Notification\ClientCreateNotification;
use Augias\NotificationBundle\Notification\NotificationManager;
use Augias\SettingsBundle\SystemConfig;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClientListener::class)]
final class ClientListenerTest extends TestCase
{
    public function testANewClientIsNotified(): void
    {
        $this->create(new Client()->setIsClient(true)->setIsSupplier(true), 1);
    }

    /**
     * Entering a purchase creates its supplier: that was announced as a new client.
     */
    public function testANewSupplierIsNot(): void
    {
        $this->create(new Client()->setIsClient(false)->setIsSupplier(true), 0);
    }

    private function create(Client $client, int $notifications): void
    {
        $manager = $this->createMock(NotificationManager::class);
        $manager->expects(self::exactly($notifications))
            ->method('sendNotification')
            ->with(self::isInstanceOf(ClientCreateNotification::class));

        new ClientListener($manager, $this->createStub(SystemConfig::class))
            ->postPersist(new LifecycleEventArgs($client, $this->createStub(EntityManagerInterface::class)));
    }
}
