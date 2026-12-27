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

namespace Augias\SaasBundle\Announcement;

use Augias\SaasBundle\Entity\ServiceAnnouncement;
use Augias\SaasBundle\Entity\ServiceAnnouncementDelivery;
use Augias\SaasBundle\Message\SendAnnouncementEmail;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Ulid;
use function array_map;
use function date_default_timezone_get;

/**
 * Announcements of the hosted service to its customers: publish one, close
 * it, and find those to show now.
 *
 * Written from the operator console. The e-mails go to whoever answers for a
 * company — its owners and administrators — once each, however many companies
 * they have.
 *
 * @see \Augias\SaasBundle\Tests\Functional\ServiceAnnouncementTest
 */
// Public: the operator console, which is not part of Augias, calls it.
#[Autoconfigure(public: true)]
final readonly class ServiceAnnouncements
{
    /**
     * A maintenance may be announced weeks ahead by e-mail; the banner comes
     * in for the last two days, so that it is still read when it counts.
     */
    public const string BANNER_AHEAD = '-2 days';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * An announcement not saved: what a preview shows and a trial copy sends.
     */
    public function draft(Ulid $id, AnnouncementKind $kind, string $title, string $message, ?DateTimeImmutable $startsAt, ?DateTimeImmutable $endsAt, bool $email, string $operator): ServiceAnnouncement
    {
        $now = $this->now();
        $startsAt = $startsAt instanceof DateTimeImmutable ? $this->stored($startsAt) : $now;

        return new ServiceAnnouncement(
            id: $id,
            kind: $kind,
            title: $title,
            message: $message,
            startsAt: $startsAt,
            endsAt: $kind === AnnouncementKind::Maintenance && $endsAt instanceof DateTimeImmutable ? $this->stored($endsAt) : null,
            shownFrom: $kind === AnnouncementKind::Maintenance ? $startsAt->modify(self::BANNER_AHEAD) : $now,
            // The e-mail is all there is to an information.
            emailed: $email || $kind === AnnouncementKind::Information,
            createdBy: $operator,
            createdAt: $now,
        );
    }

    /**
     * @return int how many people are being written to; 0 when this very
     *             announcement was already published
     */
    public function publish(ServiceAnnouncement $announcement): int
    {
        if ($this->entityManager->find(ServiceAnnouncement::class, $announcement->getId()) instanceof ServiceAnnouncement) {
            return 0;
        }

        $this->entityManager->persist($announcement);

        return $this->deliver($announcement, AnnouncementPart::Opening, $announcement->isEmailed() ? $this->recipients() : []);
    }

    /**
     * Takes the banner down. With a message, those who were e-mailed the
     * announcement are e-mailed how it ended — those, and not whoever joined
     * since and never heard of it.
     *
     * @return int how many people are being written to
     */
    public function close(ServiceAnnouncement $announcement, string $operator, ?string $message): int
    {
        if ($announcement->getClosedAt() instanceof DateTimeImmutable || $announcement->getKind() === AnnouncementKind::Information) {
            return 0;
        }

        $announcement->close($this->now(), $operator, $message);

        return $this->deliver($announcement, AnnouncementPart::Closing, $message === null ? [] : array_map(
            static fn (ServiceAnnouncementDelivery $delivery): User => $delivery->getUser(),
            $this->entityManager->getRepository(ServiceAnnouncementDelivery::class)->findBy(['announcement' => $announcement, 'part' => AnnouncementPart::Opening]),
        ));
    }

    /**
     * Sends again what failed, and only that.
     *
     * @return int how many people are being written to
     */
    public function retry(ServiceAnnouncement $announcement): int
    {
        /** @var list<ServiceAnnouncementDelivery> $failed */
        $failed = $this->entityManager->createQueryBuilder()
            ->select('d')
            ->from(ServiceAnnouncementDelivery::class, 'd')
            ->where('d.announcement = :announcement')
            ->andWhere('d.failedAt IS NOT NULL')
            ->setParameter('announcement', $announcement->getId(), UlidType::NAME)
            ->getQuery()
            ->getResult();

        foreach ($failed as $delivery) {
            $delivery->markWaiting();
        }

        return $this->dispatch($failed);
    }

    /**
     * Owners and administrators of every company, once each. Accounts that
     * are disabled or never confirmed their address cannot open Augias and
     * are left alone.
     *
     * @return list<User>
     */
    public function recipients(): array
    {
        $filters = $this->entityManager->getFilters();
        $wasEnabled = $filters->isEnabled('company');

        if ($wasEnabled) {
            $filters->disable('company');
        }

        try {
            return $this->entityManager->createQueryBuilder()
                ->select('u')
                ->from(User::class, 'u')
                ->where('u.enabled = :yes')
                ->andWhere('u.verified = :yes')
                ->andWhere('EXISTS (SELECT 1 FROM ' . Membership::class . ' m WHERE m.user = u AND m.role IN (:roles))')
                ->setParameter('yes', true, Types::BOOLEAN)
                ->setParameter('roles', [CompanyRole::Owner->value, CompanyRole::Admin->value])
                ->orderBy('u.email')
                ->getQuery()
                ->getResult();
        } finally {
            if ($wasEnabled) {
                $filters->enable('company');
            }
        }
    }

    /**
     * @return list<ServiceAnnouncement> those whose banner is up
     */
    public function shown(): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(ServiceAnnouncement::class, 'a')
            ->where('a.closedAt IS NULL')
            ->andWhere('a.kind != :information')
            ->setParameter('information', AnnouncementKind::Information->value)
            ->andWhere('a.shownFrom <= :now')
            ->andWhere('a.endsAt IS NULL OR a.endsAt > :now')
            ->setParameter('now', $this->now(), Types::DATETIME_IMMUTABLE)
            ->orderBy('a.startsAt')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<User> $users
     */
    private function deliver(ServiceAnnouncement $announcement, AnnouncementPart $part, array $users): int
    {
        $deliveries = array_map(static fn (User $user): ServiceAnnouncementDelivery => new ServiceAnnouncementDelivery($announcement, $user, $part), $users);

        foreach ($deliveries as $delivery) {
            $this->entityManager->persist($delivery);
        }

        return $this->dispatch($deliveries);
    }

    /**
     * @param list<ServiceAnnouncementDelivery> $deliveries
     */
    private function dispatch(array $deliveries): int
    {
        // Together, so that a failure half way leaves nobody forgotten: the
        // queue is in the same database.
        $this->entityManager->wrapInTransaction(function () use ($deliveries): void {
            $this->entityManager->flush();

            foreach ($deliveries as $delivery) {
                $this->bus->dispatch(new SendAnnouncementEmail($delivery->getId()));
            }
        });

        return count($deliveries);
    }

    private function now(): DateTimeImmutable
    {
        return $this->stored(DateTimeImmutable::createFromInterface($this->clock->now()));
    }

    /**
     * Doctrine writes the wall-clock time it is given and drops the zone: a
     * time typed in Paris has to be moved to the server's before it is saved.
     */
    private function stored(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }
}
