<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\ElectronicInvoicingBundle\Entity;

use Augias\ElectronicInvoicingBundle\Enum\ReformMilestone;
use Augias\ElectronicInvoicingBundle\Repository\ReformDateRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * A date of the reform that moved, for every company of the deployment. No
 * row for a date still at its default.
 */
#[ORM\Entity(repositoryClass: ReformDateRepository::class)]
#[ORM\Table(name: ReformDate::TABLE_NAME)]
class ReformDate
{
    public const string TABLE_NAME = 'einvoicing_reform_date';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[ORM\Column(type: Types::STRING, length: 20, unique: true, enumType: ReformMilestone::class)]
    private ReformMilestone $milestone;

    #[ORM\Column(name: 'required_on', type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $requiredOn;

    #[ORM\Column(name: 'changed_by', type: Types::STRING, length: 255)]
    private string $changedBy;

    #[ORM\Column(name: 'changed_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $changedAt;

    public function __construct(ReformMilestone $milestone, DateTimeImmutable $requiredOn, string $changedBy, DateTimeImmutable $changedAt)
    {
        $this->milestone = $milestone;
        $this->move($requiredOn, $changedBy, $changedAt);
    }

    public function move(DateTimeImmutable $requiredOn, string $changedBy, DateTimeImmutable $changedAt): void
    {
        $this->requiredOn = $requiredOn;
        $this->changedBy = $changedBy;
        $this->changedAt = $changedAt;
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function getMilestone(): ReformMilestone
    {
        return $this->milestone;
    }

    public function getRequiredOn(): DateTimeImmutable
    {
        return $this->requiredOn;
    }

    public function getChangedBy(): string
    {
        return $this->changedBy;
    }

    public function getChangedAt(): DateTimeImmutable
    {
        return $this->changedAt;
    }
}
