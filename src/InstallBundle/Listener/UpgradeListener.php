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

namespace Augias\InstallBundle\Listener;

use Augias\InstallBundle\Installer\Database\Migration;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Listener class to intercept requests and upgrade the database if necessary.
 *
 * Asking doctrine/migrations whether the database is up to date reads the
 * whole schema back from the server (tables, columns, foreign keys, indexes)
 * to check its history table. Done on every request, that was most of what
 * PostgreSQL spent its CPU on under load (measured on the VPS, 03/12/2026).
 * The answer can only change when the code brings new migrations, so it is
 * kept per set of migration files: an upgrade checks once, then never again.
 *
 * A database swapped underneath the same code (a restored backup) is not
 * noticed until the cache is cleared; deployments run the migrations
 * themselves anyway.
 */
readonly class UpgradeListener implements EventSubscriberInterface
{
    /**
     * @return array<string, list<int|string>>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 10],
        ];
    }

    public function __construct(
        private ?string $installed,
        private Migration $migration,
        private CacheItemPoolInterface $cache,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (null === $this->installed || '' === $this->installed) {
            return;
        }

        if (HttpKernelInterface::MAIN_REQUEST !== $event->getRequestType()) {
            return;
        }

        $upToDate = $this->cache->getItem('augias.migrations_up_to_date.' . $this->migration->fingerprint());

        if ($upToDate->isHit()) {
            return;
        }

        if (! $this->migration->isUpToDate()) {
            foreach ($this->migration->migrate() as $_) {
            }
        }

        $this->cache->save($upToDate->set(true));
    }
}
