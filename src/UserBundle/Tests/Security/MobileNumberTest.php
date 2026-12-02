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

namespace Augias\UserBundle\Tests\Security;

use Augias\UserBundle\Security\MobileNumber;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MobileNumber::class)]
final class MobileNumberTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function numbers(): iterable
    {
        yield 'nothing' => [null, ''];
        yield 'empty' => ['  ', ''];
        yield 'French, spaced' => ['06 12 34 56 78', '+33612345678'];
        yield 'French, dotted' => ['06.12.34.56.78', '+33612345678'];
        yield 'international' => ['+33 6 12 34 56 78', '+33612345678'];
        yield 'with 00' => ['0041 79 123 45 67', '+41791234567'];
        yield 'Swiss' => ['+41 79 123 45 67', '+41791234567'];
    }

    #[DataProvider('numbers')]
    public function testNormalize(?string $value, string $expected): void
    {
        self::assertSame($expected, MobileNumber::normalize($value));
    }

    public function testThePatternTakesNumbersAndNothingElse(): void
    {
        self::assertSame(1, preg_match(MobileNumber::PATTERN, '06 12 34 56 78'));
        self::assertSame(1, preg_match(MobileNumber::PATTERN, '+41 (0)79 123-45-67'));
        self::assertSame(0, preg_match(MobileNumber::PATTERN, 'appelez-moi'));
        self::assertSame(0, preg_match(MobileNumber::PATTERN, '12'));
    }
}
