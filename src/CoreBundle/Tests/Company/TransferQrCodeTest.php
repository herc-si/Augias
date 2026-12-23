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

namespace Augias\CoreBundle\Tests\Company;

use Augias\CoreBundle\Company\BankDetails;
use Augias\CoreBundle\Company\TransferQrCode;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function explode;
use function mb_strlen;
use function str_repeat;

#[CoversClass(TransferQrCode::class)]
final class TransferQrCodeTest extends TestCase
{
    private const string IBAN = 'FR7630006000011234567890189';

    public function testItCarriesWhatTheTransferNeeds(): void
    {
        $content = new TransferQrCode()->content(new BankDetails(self::IBAN, 'AGRIFRPP'), 'Martin Plomberie', BigInteger::of(100700), 'EUR', 'FACT-0042-2026');

        self::assertSame("BCD\n002\n1\nSCT\nAGRIFRPP\nMartin Plomberie\n" . self::IBAN . "\nEUR1007.00\n\n\nFACT-0042-2026", $content);
    }

    public function testTheBicMayBeMissingAndCentsAreKept(): void
    {
        $lines = explode("\n", (string) new TransferQrCode()->content(new BankDetails(self::IBAN), 'A', BigDecimal::of('5.0'), 'EUR', 'F1'));

        self::assertSame('', $lines[4]);
        self::assertSame('EUR0.05', $lines[7]);
    }

    public function testAFieldHoldsOnOneLineAndWithinItsLength(): void
    {
        $lines = explode("\n", (string) new TransferQrCode()->content(new BankDetails(self::IBAN), "Éts Lemoine\n" . str_repeat('é', 90), BigInteger::of(100), 'EUR', "FACT\r\n1"));

        self::assertCount(11, $lines);
        self::assertSame(70, mb_strlen($lines[5]));
        self::assertSame('FACT 1', $lines[10]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function noTransfer(): iterable
    {
        yield 'another currency' => ['Martin', '100', 'USD'];
        yield 'nothing left to pay' => ['Martin', '0', 'EUR'];
        yield 'overpaid' => ['Martin', '-100', 'EUR'];
        yield 'over the maximum' => ['Martin', '100000000000', 'EUR'];
        yield 'nobody to pay' => [' ', '100', 'EUR'];
    }

    #[DataProvider('noTransfer')]
    public function testNoCodeWhenThereIsNoTransferToPrepare(string $name, string $amount, string $currency): void
    {
        self::assertNull(new TransferQrCode()->content(new BankDetails(self::IBAN), $name, BigInteger::of($amount), $currency, 'F1'));
    }

    public function testTheImageIsAPng(): void
    {
        self::assertStringStartsWith('data:image/png;base64,', new TransferQrCode()->dataUri('BCD'));
    }
}
