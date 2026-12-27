<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\McpBundle\Assistant;

use Augias\McpBundle\Entity\AssistantEvent;
use Augias\McpBundle\Enum\AssistantEventKind;
use Augias\UserBundle\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Ulid;

/**
 * Writes down what the assistant did, for the company open and the person
 * signed in: who, when, which tool. Outside a company (a test, a command),
 * nothing is written.
 */
final readonly class AssistantJournal
{
    public function __construct(
        private CurrentCompany $currentCompany,
        private Security $security,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function record(AssistantEventKind $kind, ?string $tool = null, bool $failed = false): void
    {
        $this->write($kind, $tool, $failed);
    }

    /**
     * What a call to the model used, as the service counted it: the tokens it
     * read and wrote. The console multiplies them by the model's price.
     */
    public function recordCompletion(string $model, ?int $inputTokens, ?int $outputTokens, ?string $tool = null): void
    {
        $this->write(AssistantEventKind::Completion, $tool, false, $model, $inputTokens, $outputTokens);
    }

    /** A dictation turned into text, with its length when the service gave it. */
    public function recordTranscription(string $model, ?int $audioSeconds): void
    {
        $this->write(AssistantEventKind::Transcription, null, false, $model, audioSeconds: $audioSeconds);
    }

    private function write(AssistantEventKind $kind, ?string $tool, bool $failed, ?string $model = null, ?int $inputTokens = null, ?int $outputTokens = null, ?int $audioSeconds = null): void
    {
        $company = $this->currentCompany->get();

        // A tool the database refused closes the entity manager: the
        // request still gets its answer, without this line of the journal.
        if ($company === null || ! $this->entityManager->isOpen()) {
            return;
        }

        $user = $this->security->getUser();

        // One row, written on its own: a flush here would save what a tool
        // that was refused had already changed (trial of 27/12/2026).
        $this->entityManager->getConnection()->insert(
            AssistantEvent::TABLE_NAME,
            [
                'id' => new Ulid(),
                'company_id' => $company->getId(),
                'user_id' => $user instanceof User ? $user->getId() : null,
                'kind' => $kind->value,
                'tool' => $tool,
                'failed' => $failed,
                'occurred_at' => $this->clock->now(),
                'model' => $model,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'audio_seconds' => $audioSeconds,
            ],
            [
                'id' => UlidType::NAME,
                'company_id' => UlidType::NAME,
                'user_id' => UlidType::NAME,
                'failed' => Types::BOOLEAN,
                'occurred_at' => Types::DATETIME_IMMUTABLE,
            ],
        );
    }
}
