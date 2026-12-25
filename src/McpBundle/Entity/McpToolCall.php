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

namespace Augias\McpBundle\Entity;

use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Traits\Entity\CompanyAware;
use Augias\McpBundle\Repository\McpToolCallRepository;
use Augias\UserBundle\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * One tool a connected application (Claude, say) called over MCP: for whom,
 * when, which one, and whether it was refused or failed. Never what it was
 * given nor what it answered.
 *
 * A burst of calls nobody recognised (03/12/2026) could be traced to an
 * account, not to what had been asked of it: that was in the container's
 * logs, gone with the next deployment.
 *
 * The application's name is copied: the line outlives its registration. Kept
 * as long as the assistant's journal, `CompanyAware` so it leaves with the
 * company.
 */
#[ORM\Table(name: McpToolCall::TABLE_NAME)]
#[ORM\Index(name: 'mcp_tool_calls_company_user_time', columns: ['company_id', 'user_id', 'occurred_at'])]
#[ORM\Index(name: 'mcp_tool_calls_time', columns: ['occurred_at'])]
#[ORM\Entity(repositoryClass: McpToolCallRepository::class)]
class McpToolCall
{
    final public const string TABLE_NAME = 'mcp_tool_calls';

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private Ulid $id;

    use CompanyAware;

    public function __construct(
        Company $company,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: true, onDelete: 'SET NULL')]
        private readonly ?User $user,
        #[ORM\Column(name: 'application', type: Types::STRING, length: 191)]
        private readonly string $application,
        #[ORM\Column(name: 'tool', type: Types::STRING, length: 64)]
        private readonly string $tool,
        #[ORM\Column(name: 'failed', type: Types::BOOLEAN, options: ['default' => false])]
        private readonly bool $failed,
        #[ORM\Column(name: 'occurred_at', type: Types::DATETIME_IMMUTABLE)]
        private readonly DateTimeImmutable $occurredAt,
    ) {
        $this->company = $company;
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getApplication(): string
    {
        return $this->application;
    }

    public function getTool(): string
    {
        return $this->tool;
    }

    public function hasFailed(): bool
    {
        return $this->failed;
    }

    public function getOccurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
