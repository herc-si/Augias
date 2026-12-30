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

namespace Augias\ClientBundle\Tests\Intervention;

use Augias\ClientBundle\Intervention\PhotoUsage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PhotoUsage::class)]
final class PhotoUsageTest extends TestCase
{
    public function testThePhotographsDeletedAtTheSameTimeMakeRoom(): void
    {
        $usage = new PhotoUsage(900, 1_000);

        self::assertTrue($usage->hasRoomFor(100));
        self::assertFalse($usage->hasRoomFor(101));
        self::assertTrue($usage->hasRoomFor(101, freed: 1));
    }

    public function testItIsSaidWhenATenthIsLeft(): void
    {
        self::assertFalse(new PhotoUsage(899, 1_000)->isNearlyFull());
        self::assertTrue(new PhotoUsage(900, 1_000)->isNearlyFull());
        self::assertFalse(new PhotoUsage(900, 1_000)->isFull());
        self::assertTrue(new PhotoUsage(1_000, 1_000)->isFull());
    }

    /** After a move to a smaller plan. */
    public function testMoreThanThePlanGivesIsFull(): void
    {
        $usage = new PhotoUsage(2_000, 1_000);

        self::assertTrue($usage->isFull());
        self::assertTrue($usage->isNearlyFull());
        self::assertFalse($usage->hasRoomFor(1, freed: 500));
    }

    public function testItIsSaidInMegabytes(): void
    {
        $usage = new PhotoUsage(1_200_001, 500 * PhotoUsage::MEGABYTE);

        self::assertSame(2, $usage->usedMegabytes());
        self::assertSame(500, $usage->limitMegabytes());
    }
}
