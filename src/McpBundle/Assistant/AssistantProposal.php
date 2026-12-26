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

namespace Augias\McpBundle\Assistant;

use function is_array;
use function is_string;

/**
 * The changes one request asks for, planned by the model and waiting for the
 * person to confirm them all at once, with the conversation it carries on
 * from: each change's answer in it reads « Planned as @1, … » until its
 * result takes that place.
 */
final readonly class AssistantProposal
{
    /**
     * @param list<array{tool: string, arguments: array<string, mixed>}> $steps    in the order they are made, « @1 » standing for the id of what the first one makes
     * @param list<array<string, mixed>>                                 $messages the conversation as sent to the model, the system prompt left out
     */
    public function __construct(
        public array $steps,
        public array $messages,
    ) {
    }

    /**
     * @return array{steps: list<array{tool: string, arguments: array<string, mixed>}>, messages: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return ['steps' => $this->steps, 'messages' => $this->messages];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        if (! is_array($data['steps'] ?? null) || $data['steps'] === [] || ! is_array($data['messages'] ?? null)) {
            return null;
        }

        foreach ($data['steps'] as $step) {
            if (! is_array($step) || ! is_string($step['tool'] ?? null) || ! is_array($step['arguments'] ?? null)) {
                return null;
            }
        }

        /** @var list<array{tool: string, arguments: array<string, mixed>}> $steps */
        $steps = $data['steps'];
        /** @var list<array<string, mixed>> $messages */
        $messages = $data['messages'];

        return new self($steps, $messages);
    }
}
