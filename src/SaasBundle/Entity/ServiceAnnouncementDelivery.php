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

namespace Augias\SaasBundle\Entity;

use Augias\SaasBundle\Announcement\AnnouncementPart;
use Augias\UserBundle\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * One person an announcement is e-mailed to, and whether it left. Goes with
 * the account: the address is read from it, never copied here.
 */
#[ORM\Table(name: ServiceAnnouncementDelivery::TABLE_NAME)]
#[ORM\UniqueConstraint(columns: ['announcement_id', 'user_id', 'part'])]
#[ORM\Entity]
class ServiceAnnouncementDelivery
{
    final public const string TABLE_NAME = 'saas_announcement_delivery';

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\Column(name: 'sent_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $sentAt = null;

    #[ORM\Column(name: 'failed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $failedAt = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: ServiceAnnouncement::class)]
        #[ORM\JoinColumn(name: 'announcement_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private ServiceAnnouncement $announcement,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(name: 'part', type: Types::STRING, length: 10, enumType: AnnouncementPart::class)]
        private AnnouncementPart $part,
    ) {
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getAnnouncement(): ServiceAnnouncement
    {
        return $this->announcement;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getPart(): AnnouncementPart
    {
        return $this->part;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getFailedAt(): ?DateTimeImmutable
    {
        return $this->failedAt;
    }

    public function markSent(DateTimeImmutable $at): void
    {
        $this->sentAt = $at;
        $this->failedAt = null;
    }

    public function markFailed(DateTimeImmutable $at): void
    {
        $this->failedAt = $at;
    }

    public function markWaiting(): void
    {
        $this->failedAt = null;
    }
}
