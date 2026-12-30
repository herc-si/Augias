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

namespace Augias\ClientBundle\Intervention;

use Augias\SaasBundle\Feature\FeatureUsage;
use function ceil;
use function intdiv;
use function max;

/**
 * The room the photographs of a subscription take, and what its plan gives.
 *
 * @see \Augias\ClientBundle\Tests\Intervention\PhotoUsageTest
 */
final readonly class PhotoUsage
{
    /** As storage is sold: a million bytes. */
    public const int MEGABYTE = 1_000_000;

    /**
     * @param int $used  in bytes
     * @param int $limit in bytes
     */
    public function __construct(
        public int $used,
        public int $limit,
    ) {
    }

    /**
     * @param int $added in bytes
     * @param int $freed in bytes, by the photographs deleted at the same time
     */
    public function hasRoomFor(int $added, int $freed = 0): bool
    {
        return $this->used - $freed + $added <= $this->limit;
    }

    public function isFull(): bool
    {
        return $this->used >= $this->limit;
    }

    public function isNearlyFull(): bool
    {
        return $this->isFull() || new FeatureUsage()->isApproachingLimit(max(0, $this->limit - $this->used), $this->limit);
    }

    /** Rounded up: a photograph is never said to take nothing. */
    public function usedMegabytes(): int
    {
        return (int) ceil($this->used / self::MEGABYTE);
    }

    public function limitMegabytes(): int
    {
        return intdiv($this->limit, self::MEGABYTE);
    }
}
