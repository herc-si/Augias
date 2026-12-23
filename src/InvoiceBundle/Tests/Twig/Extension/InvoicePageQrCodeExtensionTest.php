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

namespace Augias\InvoiceBundle\Tests\Twig\Extension;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Twig\Extension\InvoicePageQrCodeExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[CoversClass(InvoicePageQrCodeExtension::class)]
final class InvoicePageQrCodeExtensionTest extends TestCase
{
    public function testItOpensTheInvoicesOwnPage(): void
    {
        $invoice = new Invoice();
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->expects(self::once())
            ->method('generate')
            ->with('_view_invoice_external', ['uuid' => $invoice->getUuid()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('https://factures.example.com/view/invoice/1');

        self::assertStringStartsWith('data:image/png;base64,', (string) new InvoicePageQrCodeExtension($urls)->qrCode($invoice));
    }

    #[TestWith(['http://localhost/view/invoice/1'])]
    #[TestWith(['http://127.0.0.1:8765/view/invoice/1'])]
    #[TestWith(['http://[::1]/view/invoice/1'])]
    public function testNoCodeForAnAddressNoPhoneCanOpen(string $url): void
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn($url);

        self::assertNull(new InvoicePageQrCodeExtension($urls)->qrCode(new Invoice()));
    }
}
