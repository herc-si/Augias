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

namespace Augias\PaymentBundle\Tests;

use Augias\PaymentBundle\PaidDate;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaidDate::class)]
final class PaidDateTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function values(): iterable
    {
        yield 'nothing given: today' => [null, '2026-12-02'];
        yield 'empty: today' => ['', '2026-12-02'];
        yield 'last week' => ['2026-11-25', '2026-11-25'];
        yield 'today' => ['2026-12-02', '2026-12-02'];
        yield 'tomorrow' => ['2026-12-03', null];
        yield 'not a date' => ['last week', null];
        yield 'day out of range' => ['2026-02-30', null];
        yield 'another format' => ['25/11/2026', null];
    }

    #[DataProvider('values')]
    public function testParse(?string $value, ?string $expected): void
    {
        $date = PaidDate::parse($value, new DateTimeImmutable('2026-12-02 15:30'));

        self::assertSame($expected, $date?->format('Y-m-d'));
    }
}
