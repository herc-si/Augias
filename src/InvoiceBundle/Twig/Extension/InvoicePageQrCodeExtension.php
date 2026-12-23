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

namespace Augias\InvoiceBundle\Twig\Extension;

use const PHP_URL_HOST;
use Augias\InvoiceBundle\Entity\Invoice;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;
use function in_array;
use function parse_url;

/**
 * The QR code printed on an invoice: it opens the invoice's own page, where
 * the client copies the bank details or pays online. Any phone's camera reads
 * it. The European code that fills in a transfer was tried first: French
 * banking apps rarely read it (23/12/2026).
 *
 * @see \Augias\InvoiceBundle\Tests\Twig\Extension\InvoicePageQrCodeExtensionTest
 */
final readonly class InvoicePageQrCodeExtension
{
    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * Null when the instance has no address a phone could open.
     */
    #[AsTwigFunction('invoice_page_qr_code')]
    public function qrCode(Invoice $invoice): ?string
    {
        $url = $this->urls->generate('_view_invoice_external', ['uuid' => $invoice->getUuid()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);

        if (in_array(parse_url($url, PHP_URL_HOST), [null, false, '', 'localhost', '127.0.0.1', '[::1]'], true)) {
            return null;
        }

        return new Builder(
            writer: new PngWriter(),
            data: $url,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 360,
            margin: 24,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        )->build()->getDataUri();
    }
}
