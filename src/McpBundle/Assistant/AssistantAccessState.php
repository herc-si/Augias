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

final readonly class AssistantAccessState
{
    /**
     * @param int|null $limit questions a month, or for the whole trial; null for no limit
     * @param bool     $trial whether the questions are those offered with the trial
     */
    public function __construct(
        public AssistantAccessStatus $status,
        public int $used,
        public ?int $limit,
        public bool $trial = false,
    ) {
    }

    public function isReady(): bool
    {
        return $this->status === AssistantAccessStatus::Ready;
    }
}
