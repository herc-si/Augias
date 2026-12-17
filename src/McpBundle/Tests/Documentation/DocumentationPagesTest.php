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

namespace Augias\McpBundle\Tests\Documentation;

use Augias\McpBundle\Documentation\DocumentationPages;
use Augias\McpBundle\Documentation\DocumentationSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use function array_map;
use function basename;
use function dirname;
use function file_get_contents;
use function glob;
use function preg_match_all;
use function str_ends_with;

#[CoversClass(DocumentationPages::class)]
final class DocumentationPagesTest extends TestCase
{
    private const string DOCS = __DIR__ . '/../../../../docs';

    public function testEachHeadingIsASectionWithItsAddress(): void
    {
        $sections = new DocumentationPages(__DIR__ . '/fixtures')->sections();

        self::assertSame(
            [
                ['Avoirs', 'Avoirs', 'https://augias.herc-si.fr/docs/invoices/credit-notes/'],
                ['Avoirs', 'Déjà payée : l\'avoir', 'https://augias.herc-si.fr/docs/invoices/credit-notes/#déjà-payée--lavoir'],
                ['Avoirs', 'Étapes', 'https://augias.herc-si.fr/docs/invoices/credit-notes/#étapes'],
                ['Avoirs', 'Étapes', 'https://augias.herc-si.fr/docs/invoices/credit-notes/#étapes-1'],
            ],
            array_map(static fn (DocumentationSection $s): array => [$s->page, $s->heading, $s->url], $sections),
        );

        // Links and notes without their marks, a comment in code left where it is.
        self::assertSame("Un avoir corrige une facture émise.\n\nÀ savoir\nIl se numérote à part.", $sections[0]->text);
        self::assertStringContainsString('# Pas un titre', $sections[2]->text);
    }

    /**
     * The addresses handed out are those the pages link each other with,
     * which the site's own build checks.
     */
    public function testTheAnchorsAreTheOnesThePagesUse(): void
    {
        $urls = array_map(static fn (DocumentationSection $s): string => $s->url, new DocumentationPages(self::DOCS)->sections());
        $checked = 0;

        foreach (glob(self::DOCS . '/docs/*/*.md') ?: [] as $file) {
            preg_match_all('#\]\((?:\./|\.\./([\w-]+)/)?([\w-]+)\.md\#([^)\s]+)\)#', (string) file_get_contents($file), $links, \PREG_SET_ORDER);

            foreach ($links as [, $folder, $page, $anchor]) {
                $url = DocumentationPages::URL . ($folder !== '' ? $folder : basename(dirname($file))) . '/' . $page . '/#' . $anchor;
                self::assertContains($url, $urls, $file);
                ++$checked;
            }
        }

        self::assertGreaterThan(10, $checked);
    }

    public function testBothLanguagesAreThereAndAMissingFolderIsEmpty(): void
    {
        $pages = new DocumentationPages(self::DOCS);
        self::assertGreaterThan(400, \count($pages->sections()));

        foreach ($pages->sections('en') as $section) {
            self::assertStringStartsWith('https://augias.herc-si.fr/docs/en/', $section->url);
            self::assertFalse(str_ends_with($section->url, 'index/'));
        }

        self::assertSame([], new DocumentationPages('/nowhere')->sections());
    }
}
