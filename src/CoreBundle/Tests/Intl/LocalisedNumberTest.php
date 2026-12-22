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

namespace Augias\CoreBundle\Tests\Intl;

use Augias\CoreBundle\Intl\LocalisedNumber;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocalisedNumber::class)]
final class LocalisedNumberTest extends TestCase
{
    #[TestWith(['20.0000', 'fr_FR', "20\u{00A0}%"])]
    #[TestWith(['5.5000', 'fr_FR', "5,5\u{00A0}%"])]
    #[TestWith(['2.1', 'fr_FR', "2,1\u{00A0}%"])]
    #[TestWith(['0.0000', 'fr_FR', "0\u{00A0}%"])]
    #[TestWith(['20.0000', 'en_US', '20%'])]
    #[TestWith(['8.875', 'en_US', '8.875%'])]
    public function testARateReadsAsItsReaderWritesIt(string $stored, string $locale, string $expected): void
    {
        self::assertSame($expected, LocalisedNumber::percentage($stored, $locale));
    }

    #[TestWith(['4.5', 'fr_FR', '4,5'])]
    #[TestWith(['3', 'fr_FR', '3'])]
    #[TestWith(['1250.5', 'fr_FR', "1\u{00A0}250,5"])]
    #[TestWith(['0.3333', 'fr_FR', '0,3333'])]
    #[TestWith(['', 'fr_FR', ''])]
    #[TestWith(['4.5', 'en_US', '4.5'])]
    public function testAQuantityToo(string $stored, string $locale, string $expected): void
    {
        self::assertSame($expected, LocalisedNumber::decimal($stored, $locale));
    }
}
