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

namespace Augias\CoreBundle\Tests\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use function dirname;
use function preg_match_all;

/**
 * A stylesheet, font or script fetched from another host hands the address of
 * whoever reads the page over to it: a user, or the client who opens an
 * invoice. They come with the application instead (assets/app.ts).
 */
final class NoRemoteAssetTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function patterns(): iterable
    {
        yield 'stylesheet, font or preconnect' => ['/<link\b[^>]*\bhref\s*=\s*["\']\s*(?:https?:)?\/\/[^>]*>/i'];
        yield 'script' => ['/<script\b[^>]*\bsrc\s*=\s*["\']\s*(?:https?:)?\/\/[^>]*>/i'];
        yield 'CSS import or font file' => ['/(?:@import\s+(?:url\()?|\bsrc:\s*url\()\s*["\']?\s*(?:https?:)?\/\/[^;]*/i'];
    }

    #[DataProvider('patterns')]
    public function testNoPageLoadsAnAssetFromAnotherHost(string $pattern): void
    {
        $root = dirname(__DIR__, 4);
        $files = new Finder()->files()
            ->in([$root . '/src', $root . '/templates', $root . '/assets'])
            ->name(['*.twig', '*.scss', '*.css'])
            ->notPath('Tests');

        $found = [];
        foreach ($files as $file) {
            if (preg_match_all($pattern, $file->getContents(), $matches) > 0) {
                foreach ($matches[0] as $match) {
                    $found[] = $file->getRelativePathname() . ': ' . $match;
                }
            }
        }

        self::assertSame([], $found, 'Add the package to package.json and import it in assets/app.ts.');
    }
}
