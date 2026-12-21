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

namespace Augias\MailerBundle\Tests\Mime;

use Augias\MailerBundle\Mime\PlainTextConverter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlainTextConverter::class)]
final class PlainTextConverterTest extends TestCase
{
    public function testItReadsWithoutTheStylesImagesOrBlankRuns(): void
    {
        $html = <<<'HTML'
            <html><head><style>body { font-family: sans-serif; }</style></head>
            <body>
                <img src="data:image/png;base64,iVBORw0KGgo=" alt="Logo">
                <table><tr><td>

                    <p>Bonjour Jane &amp; Paul,</p>


                    <p>Votre facture <strong>FACT-0001</strong> est disponible : <a href="https://example.org/f/1">voir la facture</a>.</p>
                </td></tr></table>
            </body></html>
            HTML;

        $text = new PlainTextConverter()->convert($html, 'utf-8');

        self::assertSame(
            "Bonjour Jane & Paul,\n\nVotre facture **FACT-0001** est disponible : [voir la facture](https://example.org/f/1).\n",
            $text,
        );
    }
}
