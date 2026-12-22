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

namespace Augias\CoreBundle\Tests\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use function dirname;
use function preg_match_all;

/**
 * The hosted service sends a Content-Security-Policy whose script-src has no
 * 'unsafe-inline': a script written into the page, an on…= attribute or a
 * javascript: link is refused by the browser, so the button or confirmation
 * it drives silently does nothing. Behaviour lives in Stimulus controllers
 * (assets/controllers), wired with data-controller and data-action. Should
 * an injection ever slip past Twig's escaping, it has nothing to run.
 */
final class NoInlineScriptTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function patterns(): iterable
    {
        // A <script> without src; data blocks (JSON, JSON-LD, templates) are not run.
        yield 'inline <script>' => ['/<script(?![^>]*\bsrc=)(?![^>]*type="(?:application\/(?:ld\+)?json|text\/template)")[^>]*>/i', 'move the code to a Stimulus controller'];
        yield 'on…= handler' => ['/<[a-z][^>]*\son[a-z]+\s*=\s*["\']/i', 'use data-action with a Stimulus controller (confirm, page, …)'];
        yield 'javascript: link' => ['/\bhref\s*=\s*["\']\s*javascript:/i', 'use a real link, or data-action'];
    }

    #[DataProvider('patterns')]
    public function testNoTemplateRunsInlineScript(string $pattern, string $instead): void
    {
        $root = dirname(__DIR__, 4);
        $templates = new Finder()->files()->in([$root . '/src', $root . '/templates'])->name('*.twig')->notPath('Tests')
            // The pages served as they are, such as the service worker's offline page.
            ->append(new Finder()->files()->in($root . '/public')->depth(0)->name('*.html'));

        $found = [];
        foreach ($templates as $template) {
            if (preg_match_all($pattern, $template->getContents(), $matches) > 0) {
                foreach ($matches[0] as $match) {
                    $found[] = $template->getRelativePathname() . ': ' . $match;
                }
            }
        }

        self::assertSame([], $found, 'Refused by the CSP; ' . $instead . '.');
    }
}
