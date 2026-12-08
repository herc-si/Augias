<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\BillBundle\Tests\Import;

use Augias\BillBundle\Import\InvoiceText;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvoiceText::class)]
final class InvoiceTextTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testAnAmountIsFoundHoweverItIsWritten(string $text, string $amount, bool $found): void
    {
        self::assertSame($found, new InvoiceText($text)->hasAmount(BigDecimal::of($amount)));
    }

    /**
     * @return iterable<array{string, string, bool}>
     */
    public static function amounts(): iterable
    {
        yield ['Total TTC 1 234,50 €', '1234.50', true];
        yield ["Total TTC 1\u{202F}234,50\u{00A0}€", '1234.50', true];
        yield ['Total 1.234,50 EUR', '1234.50', true];
        yield ['Total $1,234.50', '1234.50', true];
        yield ['Total 1234.5', '1234.50', true];
        yield ['Total 1 200 €', '1200.00', true];
        yield ['Total 1 200,00 €.', '1200.00', true];
        yield ['Total 1 234 567,89', '1234567.89', true];
        yield ['Total 0,90 €', '0.90', true];
        // Part of another figure is not the figure.
        yield ['Total 11234,50 €', '1234.50', false];
        yield ['Total 1234,56 €', '1234.50', false];
        yield ['Total 120,45 €', '120.00', false];
        yield ['Total 1200 €', '120.00', false];
        yield ['Total 99,00 €', '100.00', false];
    }

    #[DataProvider('dates')]
    public function testADateIsFoundHoweverItIsWritten(string $text, string $date, bool $found): void
    {
        self::assertSame($found, new InvoiceText($text)->hasDate(new DateTimeImmutable($date)));
    }

    /**
     * @return iterable<array{string, string, bool}>
     */
    public static function dates(): iterable
    {
        yield ['Date : 08/12/2026', '2026-12-08', true];
        yield ['Date : 8.12.26', '2026-12-08', true];
        yield ['Date: 2026-12-08', '2026-12-08', true];
        yield ['Le 8 décembre 2026', '2026-12-08', true];
        yield ['Le 1er août 2026', '2026-08-01', true];
        yield ['December 8, 2026', '2026-12-08', true];
        yield ['8 Dec 2026', '2026-12-08', true];
        yield ['Date : 18/12/2026', '2026-12-08', false];
        yield ['Le 8 novembre 2026', '2026-12-08', false];
        yield ['Le 8 juillet 2026', '2026-06-08', false];
        yield ['Échéance à 30 jours', '2026-12-08', false];
    }

    public function testANameOrANumberWhateverTheSpacesAndTheCase(): void
    {
        $text = new InvoiceText("ACME   Fournitures\nSIRET 123 456 789 00012\nFacture F 2026-12");

        self::assertTrue($text->has('Acme Fournitures'));
        self::assertTrue($text->has('12345678900012'));
        self::assertTrue($text->has('F2026-12'));
        self::assertFalse($text->has('Autre société'));
        self::assertFalse($text->has(' '));
    }
}
