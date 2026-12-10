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

    /**
     * Created from an invoice, an import or the assistant, a client had no
     * currency, and the reports put its documents apart under none.
     */
    public function testANewClientWithNoCurrencyTakesTheCompanys(): void
    {
        $client = new Client();
        $this->prePersist($client, 'EUR');

        self::assertSame('EUR', $client->getCurrencyCode(), 'Stored, not only held as an object.');
        self::assertSame('EUR', $client->getCurrency()->getCode());
    }

    public function testAClientsOwnCurrencyIsKept(): void
    {
        $client = new Client()->setCurrencyCode('USD');
        $this->prePersist($client, 'EUR');

        self::assertSame('USD', $client->getCurrencyCode());
    }

    private function prePersist(Client $client, string $companyCurrency): void
    {
        $config = $this->createStub(SystemConfig::class);
        $config->method('get')->willReturnMap([[SystemConfig::CURRENCY_CONFIG_PATH, null, $companyCurrency]]);

        new ClientListener($this->createStub(NotificationManager::class), $config)
            ->prePersist(new LifecycleEventArgs($client, $this->createStub(EntityManagerInterface::class)));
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
