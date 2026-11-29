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

use Augias\UserBundle\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * An invitation followed by someone who has not created their company yet.
 *
 * Kept with the account rather than in the session: the address is checked
 * from a link in an e-mail, often opened on another device, and the company
 * is created after that. One per account; following a second link replaces
 * the first. Removed once a company has used it.
 */
#[ORM\Table(name: TrialInvitationClaim::TABLE_NAME)]
#[ORM\Entity]
class TrialInvitationClaim
{
    final public const string TABLE_NAME = 'saas_trial_invitation_claim';

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    public function __construct(
        #[ORM\OneToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', unique: true, nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\ManyToOne(targetEntity: TrialInvitation::class)]
        #[ORM\JoinColumn(name: 'invitation_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private TrialInvitation $invitation,
        #[ORM\Column(name: 'claimed_at', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $claimedAt,
    ) {
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getInvitation(): TrialInvitation
    {
        return $this->invitation;
    }

    public function setInvitation(TrialInvitation $invitation, DateTimeImmutable $at): void
    {
        $this->invitation = $invitation;
        $this->claimedAt = $at;
    }

    public function getClaimedAt(): DateTimeImmutable
    {
        return $this->claimedAt;
    }
}
