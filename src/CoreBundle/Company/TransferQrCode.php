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

namespace Augias\CoreBundle\Company;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use function implode;
use function in_array;
use function mb_substr;
use function preg_replace;
use function strlen;
use function trim;

/**
 * The QR code a banking app reads to prepare a SEPA transfer (European
 * Payments Council, EPC069-12): who to pay, on which account, how much and
 * with which reference. It starts nothing: the client confirms in their bank.
 *
 * Not every bank reads it: whatever shows it also prints the details.
 *
 * @see \Augias\CoreBundle\Tests\Company\TransferQrCodeTest
 */
final readonly class TransferQrCode
{
    /** The largest amount the format carries, in cents: 999 999 999.99. */
    private const string MAXIMUM = '99999999999';

    private const int NAME_LENGTH = 70;

    private const int REFERENCE_LENGTH = 140;

    /**
     * The text of the code, or null when no transfer can be prepared: another
     * currency than the euro, nothing left to pay, or nobody to pay.
     *
     * @param BigNumber $amount in cents
     */
    public function content(BankDetails $bank, string $beneficiary, BigNumber $amount, string $currency, string $reference): ?string
    {
        $cents = $amount->toBigDecimal()->toScale(0, RoundingMode::HalfEven);
        $name = self::line($beneficiary, self::NAME_LENGTH);

        if ('EUR' !== $currency || '' === $name || ! $cents->isPositive() || $cents->isGreaterThan(self::MAXIMUM)) {
            return null;
        }

        return implode("\n", [
            'BCD',
            // Version 2: the BIC may be left out.
            '002',
            // UTF-8.
            '1',
            'SCT',
            in_array(strlen((string) $bank->bic), [8, 11], true) ? $bank->bic : '',
            $name,
            $bank->iban,
            'EUR' . BigDecimal::ofUnscaledValue($cents->toBigInteger(), 2),
            // No purpose code, and no structured reference: the invoice
            // number goes as free text, as someone would type it.
            '',
            '',
            self::line($reference, self::REFERENCE_LENGTH),
        ]);
    }

    /**
     * The code as an image a page or a PDF can show as it is.
     */
    public function dataUri(string $content): string
    {
        return new Builder(
            writer: new PngWriter(),
            data: $content,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 360,
            margin: 24,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        )->build()->getDataUri();
    }

    /**
     * Each field holds on one line: a line break would shift all that follow.
     */
    private static function line(string $value, int $length): string
    {
        return trim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, $length));
    }
}
