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

use Augias\SaasBundle\Gift\GiftReason;
use Augias\SaasBundle\Gift\GiftUnit;
use DateInterval;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * A link an operator hands out: whoever signs up through it tries one plan
 * for a set time, instead of the default plan's trial.
 *
 * It may be capped in uses and in time, and revoked. Each company it opened
 * is a GiftedTime row pointing back at it, which is also how its uses are
 * counted against the cap.
 *
 * @see \Augias\SaasBundle\Gift\TrialInvitations
 */
#[ORM\Table(name: TrialInvitation::TABLE_NAME)]
#[ORM\UniqueConstraint(columns: ['code'])]
#[ORM\Entity]
class TrialInvitation
{
    final public const string TABLE_NAME = 'saas_trial_invitation';

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    #[ORM\Column(name: 'uses', type: Types::INTEGER)]
    private int $uses = 0;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $revokedAt = null;

    public function __construct(
        #[ORM\Column(name: 'code', type: Types::STRING, length: 40)]
        private string $code,
        #[ORM\ManyToOne(targetEntity: Plan::class)]
        #[ORM\JoinColumn(name: 'plan_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private Plan $plan,
        #[ORM\Column(name: 'amount', type: Types::INTEGER)]
        private int $amount,
        #[ORM\Column(name: 'unit', type: Types::STRING, length: 10, enumType: GiftUnit::class)]
        private GiftUnit $unit,
        #[ORM\Column(name: 'reason', type: Types::STRING, length: 30, enumType: GiftReason::class)]
        private GiftReason $reason,
        #[ORM\Column(name: 'label', type: Types::STRING, length: 255)]
        private string $label,
        #[ORM\Column(name: 'max_uses', type: Types::INTEGER, nullable: true)]
        private ?int $maxUses,
        #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?DateTimeImmutable $expiresAt,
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

    public function getCode(): string
    {
        return $this->code;
    }

    public function getPlan(): Plan
    {
        return $this->plan;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    public function getUnit(): GiftUnit
    {
        return $this->unit;
    }

    public function getDuration(): DateInterval
    {
        return $this->unit->interval($this->amount);
    }

    public function getReason(): GiftReason
    {
        return $this->reason;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getMaxUses(): ?int
    {
        return $this->maxUses;
    }

    public function getUses(): int
    {
        return $this->uses;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getRevokedAt(): ?DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function revoke(DateTimeImmutable $at): void
    {
        $this->revokedAt ??= $at;
    }

    public function isUsable(DateTimeImmutable $now): bool
    {
        return $this->revokedAt === null
            && ($this->expiresAt === null || $this->expiresAt > $now)
            && ($this->maxUses === null || $this->uses < $this->maxUses);
    }
}
