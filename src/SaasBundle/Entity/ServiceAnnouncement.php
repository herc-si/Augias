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

use Augias\SaasBundle\Announcement\AnnouncementKind;
use Augias\SaasBundle\Announcement\AnnouncementOutcome;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * A maintenance or an incident the hosted service tells its customers about:
 * a banner on every page while it matters and, if asked, an e-mail.
 *
 * About the service, not about a company: every customer sees the same one.
 *
 * @see \Augias\SaasBundle\Announcement\ServiceAnnouncements
 */
#[ORM\Table(name: ServiceAnnouncement::TABLE_NAME)]
#[ORM\Entity]
class ServiceAnnouncement
{
    final public const string TABLE_NAME = 'saas_announcement';

    final public const int TITLE_LENGTH = 150;

    #[ORM\Column(name: 'closed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[ORM\Column(name: 'closed_by', type: Types::STRING, length: 255, nullable: true)]
    private ?string $closedBy = null;

    #[ORM\Column(name: 'closing_message', type: Types::TEXT, nullable: true)]
    private ?string $closingMessage = null;

    /**
     * The id is given, not generated: the form that publishes carries it, so
     * the same form sent twice is one announcement and one round of e-mails.
     */
    public function __construct(
        #[ORM\Column(name: 'id', type: UlidType::NAME)]
        #[ORM\Id]
        private Ulid $id,
        #[ORM\Column(name: 'kind', type: Types::STRING, length: 20, enumType: AnnouncementKind::class)]
        private AnnouncementKind $kind,
        #[ORM\Column(name: 'title', type: Types::STRING, length: self::TITLE_LENGTH)]
        private string $title,
        #[ORM\Column(name: 'message', type: Types::TEXT)]
        private string $message,
        #[ORM\Column(name: 'starts_at', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $startsAt,
        #[ORM\Column(name: 'ends_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?DateTimeImmutable $endsAt,
        #[ORM\Column(name: 'shown_from', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $shownFrom,
        #[ORM\Column(name: 'emailed', type: Types::BOOLEAN)]
        private bool $emailed,
        #[ORM\Column(name: 'created_by', type: Types::STRING, length: 255)]
        private string $createdBy,
        #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $createdAt,
    ) {
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getKind(): AnnouncementKind
    {
        return $this->kind;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getStartsAt(): DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): ?DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function getShownFrom(): DateTimeImmutable
    {
        return $this->shownFrom;
    }

    public function isEmailed(): bool
    {
        return $this->emailed;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getClosedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getClosedBy(): ?string
    {
        return $this->closedBy;
    }

    public function getClosingMessage(): ?string
    {
        return $this->closingMessage;
    }

    public function close(DateTimeImmutable $at, string $by, ?string $message): void
    {
        $this->closedAt = $at;
        $this->closedBy = $by;
        $this->closingMessage = $message;
    }

    /**
     * Not closed, and for a maintenance its end not yet passed. An
     * information is over once sent.
     */
    public function isOpen(DateTimeImmutable $now): bool
    {
        return $this->kind !== AnnouncementKind::Information
            && ! $this->closedAt instanceof DateTimeImmutable
            && (! $this->endsAt instanceof DateTimeImmutable || $this->endsAt > $now);
    }

    public function isShown(DateTimeImmutable $now): bool
    {
        return $this->isOpen($now) && $this->shownFrom <= $now;
    }

    /**
     * What closing it at that moment means.
     */
    public function outcomeAt(DateTimeImmutable $at): AnnouncementOutcome
    {
        return match (true) {
            $this->kind === AnnouncementKind::Incident => AnnouncementOutcome::Resolved,
            $at < $this->startsAt => AnnouncementOutcome::Cancelled,
            default => AnnouncementOutcome::Finished,
        };
    }
}
