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

use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Gift\GiftReason;
use Augias\SaasBundle\Gift\GiftUnit;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * Time offered to a company: by an operator (a promotion, loyalty, a
 * failure on our side…), or by the invitation it signed up through.
 *
 * What it changed is written down as it was: the end before and after, and
 * whether the date pushed back was Stripe's next payment or a trial's end.
 * The customer sees the time and the reason on their subscription page; the
 * comment is the operator's and stays in the console.
 *
 * The association is named "company" on purpose: the company filter scopes
 * it to the open company, which is what the customer's page wants. The
 * console reads across companies with that filter off.
 *
 * @see \Augias\SaasBundle\Gift\GiftedTimeGranter
 */
#[ORM\Table(name: GiftedTime::TABLE_NAME)]
#[ORM\Index(columns: ['company_id', 'granted_at'])]
#[ORM\Entity]
class GiftedTime
{
    final public const string TABLE_NAME = 'saas_gifted_time';

    /**
     * Who granted time an invitation gave, in place of an operator.
     */
    final public const string BY_INVITATION = 'invitation';

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Company::class)]
        #[ORM\JoinColumn(name: 'company_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private Company $company,
        #[ORM\ManyToOne(targetEntity: Plan::class)]
        #[ORM\JoinColumn(name: 'plan_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
        private ?Plan $plan,
        #[ORM\Column(name: 'amount', type: Types::INTEGER)]
        private int $amount,
        #[ORM\Column(name: 'unit', type: Types::STRING, length: 10, enumType: GiftUnit::class)]
        private GiftUnit $unit,
        #[ORM\Column(name: 'reason', type: Types::STRING, length: 30, enumType: GiftReason::class)]
        private GiftReason $reason,
        #[ORM\Column(name: 'comment', type: Types::TEXT, nullable: true)]
        private ?string $comment,
        #[ORM\Column(name: 'granted_by', type: Types::STRING, length: 255)]
        private string $grantedBy,
        #[ORM\Column(name: 'granted_at', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $grantedAt,
        #[ORM\Column(name: 'previous_end', type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?DateTimeImmutable $previousEnd,
        #[ORM\Column(name: 'new_end', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $newEnd,
        #[ORM\Column(name: 'billed_by_stripe', type: Types::BOOLEAN)]
        private bool $billedByStripe,
        #[ORM\ManyToOne(targetEntity: TrialInvitation::class)]
        #[ORM\JoinColumn(name: 'invitation_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
        private ?TrialInvitation $invitation = null,
    ) {
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getPlan(): ?Plan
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

    public function getReason(): GiftReason
    {
        return $this->reason;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getGrantedBy(): string
    {
        return $this->grantedBy;
    }

    public function getGrantedAt(): DateTimeImmutable
    {
        return $this->grantedAt;
    }

    public function getPreviousEnd(): ?DateTimeImmutable
    {
        return $this->previousEnd;
    }

    public function getNewEnd(): DateTimeImmutable
    {
        return $this->newEnd;
    }

    public function isBilledByStripe(): bool
    {
        return $this->billedByStripe;
    }

    public function getInvitation(): ?TrialInvitation
    {
        return $this->invitation;
    }
}
