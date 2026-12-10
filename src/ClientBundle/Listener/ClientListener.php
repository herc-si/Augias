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

namespace Augias\ClientBundle\Listener;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Enum\ClientStatus;
use Augias\ClientBundle\Notification\ClientCreateNotification;
use Augias\NotificationBundle\Notification\NotificationManager;
use Augias\SettingsBundle\SystemConfig;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Doctrine\Persistence\ObjectManager;
use Money\Currency;

#[AsDoctrineListener(Events::prePersist)]
#[AsDoctrineListener(Events::postPersist)]
#[AsDoctrineListener(Events::postLoad)]
final readonly class ClientListener
{
    public function __construct(
        private NotificationManager $notification,
        private SystemConfig $config,
    ) {
    }

    /**
     * @param LifecycleEventArgs<ObjectManager> $event
     */
    public function prePersist(LifecycleEventArgs $event): void
    {
        $entity = $event->getObject();

        if (! $entity instanceof Client) {
            return;
        }

        if (! $entity->getId() && ! $entity->getStatus()) {
            $entity->setStatus(ClientStatus::Active);
        }

        // Every way of creating a client but the full form left it without a
        // currency — the quick one on an invoice, the import, the assistant —
        // and the reports then had amounts in no currency, apart from the rest.
        // This sat under the status check above, which never holds: a new
        // client is already active.
        if (null === $entity->getCurrencyCode()) {
            // Not yet attached to a company, it is being created in the current one.
            $currency = $this->config->get(SystemConfig::CURRENCY_CONFIG_PATH, null !== $entity->getCompanyId() ? $entity->getCompany() : null);

            if (null !== $currency && '' !== $currency) {
                // The code is what is stored; the Currency object alone was not.
                $entity->setCurrencyCode($currency)->setCurrency(new Currency($currency));
            }
        }
    }

    /**
     * @param LifecycleEventArgs<ObjectManager> $event
     */
    public function postLoad(LifecycleEventArgs $event): void
    {
        $entity = $event->getObject();

        if (! $entity instanceof Client) {
            return;
        }

        if (null === $entity->getCurrencyCode()) {
            $entity->setCurrency($this->config->getCurrency());
        } else {
            $entity->setCurrency(new Currency($entity->getCurrencyCode()));
        }
    }

    /**
     * @param LifecycleEventArgs<ObjectManager> $event
     */
    public function postPersist(LifecycleEventArgs $event): void
    {
        $entity = $event->getObject();

        if (! $entity instanceof Client) {
            return;
        }

        // A supplier, often created along with a purchase, is not a new client.
        if (! $entity->isClient()) {
            return;
        }

        $this->notification->sendNotification(new ClientCreateNotification(['client' => $entity]));
    }
}
