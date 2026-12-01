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

namespace Augias\CoreBundle\Tests\Twig\Extension;

use Augias\CoreBundle\Twig\Extension\FrenchFirstOfMonthExtension;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * "1er janvier", not "1 janvier" (Rémi, 01/12/2026).
 */
#[CoversClass(FrenchFirstOfMonthExtension::class)]
final class FrenchFirstOfMonthExtensionTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dates(): iterable
    {
        yield 'first, long' => ['2027-01-01', 'fr', '1er janvier 2027'];
        yield 'eleventh' => ['2027-01-11', 'fr', '11 janvier 2027'];
        yield 'twenty-first' => ['2027-01-21', 'fr', '21 janvier 2027'];
        yield 'english' => ['2027-01-01', 'en', 'January 1, 2027'];
    }

    #[DataProvider('dates')]
    public function testTheFirstOfTheMonthInTheTemplates(string $date, string $locale, string $expected): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        $rendered = $twig->createTemplate("{{ date|format_date('long', locale: locale) }}")->render([
            'date' => new DateTimeImmutable($date . ' 12:00:00'),
            'locale' => $locale,
        ]);

        self::assertSame($expected, $rendered);
    }

    public function testOtherShapes(): void
    {
        self::assertSame('vendredi 1er janvier 2027', FrenchFirstOfMonthExtension::firstOfMonth('vendredi 1 janvier 2027', 'fr'));
        self::assertSame('1er janv. 2027', FrenchFirstOfMonthExtension::firstOfMonth('1 janv. 2027', 'fr'));
        self::assertSame('01/01/2027', FrenchFirstOfMonthExtension::firstOfMonth('01/01/2027', 'fr'));
        self::assertSame('1 article', FrenchFirstOfMonthExtension::firstOfMonth('1 article', 'en'));
    }
}
