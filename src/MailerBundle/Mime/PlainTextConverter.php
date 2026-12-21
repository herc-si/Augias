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

namespace Augias\MailerBundle\Mime;

use const ENT_HTML5;
use const ENT_QUOTES;
use League\HTMLToMarkdown\HtmlConverter;
use Symfony\Component\Mime\HtmlToTextConverter\HtmlToTextConverterInterface;
use function html_entity_decode;
use function implode;
use function preg_replace;
use function preg_split;
use function trim;

/**
 * The plain-text part of an email with no text template of its own, made
 * from its HTML. Symfony stripped the tags, which left the style sheet and
 * the layout's blank lines in it (recette du 21/12/2026). As Markdown, links
 * and lists read; images — the logo, inline in base64 — and scripts are left
 * out, and blank lines are run together.
 *
 * @see \Augias\MailerBundle\Tests\Mime\PlainTextConverterTest
 */
final readonly class PlainTextConverter implements HtmlToTextConverterInterface
{
    private HtmlConverter $converter;

    public function __construct()
    {
        $this->converter = new HtmlConverter([
            'hard_break' => true,
            'strip_tags' => true,
            'remove_nodes' => 'head style script img',
        ]);
    }

    public function convert(string $html, string $charset): string
    {
        $lines = preg_split('/\R/', $this->converter->convert($html)) ?: [];

        foreach ($lines as $i => $line) {
            // Non-breaking spaces too: the layouts pad their cells with them.
            $lines[$i] = (string) preg_replace('/[\s\x{00A0}\x{200B}]+$/u', '', $line);
        }

        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));

        // Plain text: « Terms & Conditions », not « Terms &amp; Conditions ».
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8') . "\n";
    }
}
