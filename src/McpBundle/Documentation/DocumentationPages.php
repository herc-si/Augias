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

namespace Augias\McpBundle\Documentation;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function explode;
use function file_get_contents;
use function implode;
use function in_array;
use function is_dir;
use function ltrim;
use function mb_strtolower;
use function preg_match;
use function preg_replace;
use function rtrim;
use function sort;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * The user documentation as it ships with the application (docs/), cut into
 * one section per heading, each with the address it is published at: the
 * pages answer for the version that runs, with nothing to index or deploy.
 *
 * @see \Augias\McpBundle\Tests\Documentation\DocumentationPagesTest
 */
final readonly class DocumentationPages
{
    /** Where docs/ is published (docs/docusaurus.config.ts). */
    public const string URL = 'https://augias.herc-si.fr/docs/';

    /** The languages, each with its folder under docs/ and its path on the site. */
    private const array LANGUAGES = [
        'fr' => ['docs', ''],
        'en' => ['i18n/en/docusaurus-plugin-content-docs/current', 'en/'],
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/docs')]
        private string $directory,
    ) {
    }

    /**
     * @return list<DocumentationSection>
     */
    public function sections(string $language = 'fr'): array
    {
        [$folder, $path] = self::LANGUAGES[$language] ?? self::LANGUAGES['fr'];
        $root = $this->directory . '/' . $folder;

        // Left out of an install to save space: nothing to search.
        if (! is_dir($root)) {
            return [];
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && in_array($file->getExtension(), ['md', 'mdx'], true)) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);
        $sections = [];

        foreach ($files as $file) {
            $relative = substr($file, strlen($root) + 1);
            $sections = [...$sections, ...self::page((string) file_get_contents($file), self::URL . $path, $relative)];
        }

        return $sections;
    }

    /**
     * @return list<DocumentationSection>
     */
    private static function page(string $markdown, string $base, string $relative): array
    {
        $front = '';

        if (preg_match('/\A---\n(.*?)\n---\n/s', $markdown, $match) === 1) {
            $front = $match[1];
            $markdown = substr($markdown, strlen($match[0]));
        }

        $title = self::field($front, 'title');
        $path = self::field($front, 'slug');
        $path = $path !== '' ? ltrim($path, '/') : (string) preg_replace(['/\.mdx?$/', '#(^|/)index$#'], ['', ''], $relative);
        $url = $base . ($path === '' ? '' : rtrim($path, '/') . '/');

        $sections = [];
        $seen = [];
        $fenced = false;
        $heading = $title;
        $anchor = '';
        $lines = [];

        $close = static function (string $heading, string $anchor) use (&$sections, &$lines, $title, $url, $front): void {
            $text = self::plain(implode("\n", $lines));

            if ($text !== '') {
                $sections[] = new DocumentationSection($title, $heading, $url . ($anchor === '' ? '' : '#' . $anchor), $text, $anchor === '' ? self::field($front, 'description') : '');
            }

            $lines = [];
        };

        foreach (explode("\n", $markdown) as $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $fenced = ! $fenced;
            }

            // A « # » in a block of code is a comment.
            if ($fenced || preg_match('/^(#{1,6})\s+(.+?)\s*$/', $line, $match) !== 1) {
                $lines[] = $line;

                continue;
            }

            $close($heading, $anchor);

            $text = self::inline($match[2]);

            if (strlen($match[1]) === 1) {
                $heading = $text;
                $title = $title !== '' ? $title : $text;
                $anchor = '';

                continue;
            }

            $heading = $text;
            $anchor = self::anchor($text);
            $seen[$anchor] = ($seen[$anchor] ?? -1) + 1;
            $anchor .= $seen[$anchor] > 0 ? '-' . $seen[$anchor] : '';
        }

        $close($heading, $anchor);

        return $sections;
    }

    private static function field(string $front, string $name): string
    {
        return preg_match('/^' . $name . ':\s*(.+?)\s*$/m', $front, $match) === 1 ? trim($match[1], '"\'') : '';
    }

    /**
     * The address of a heading, as Docusaurus makes it (github-slugger):
     * accents kept, punctuation dropped, spaces to dashes.
     */
    private static function anchor(string $heading): string
    {
        return str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{M}\p{N}_\- ]/u', '', mb_strtolower($heading)));
    }

    private static function inline(string $text): string
    {
        return (string) preg_replace(['/!\[([^\]]*)\]\([^)]*\)/', '/\[([^\]]+)\]\([^)]*\)/', '/\*\*(.+?)\*\*/', '/`([^`]+)`/'], ['$1', '$1', '$1', '$1'], $text);
    }

    /**
     * The text without what only lays it out: links (relative ones lead
     * nowhere outside the site), components, notes' marks.
     */
    private static function plain(string $markdown): string
    {
        $markdown = (string) preg_replace([
            '/^import .+$/m',
            '/^:::\w*(?:\[(.+)\])?\s*$/m',
            '/!\[[^\]]*\]\([^)]*\)/',
            '/\[([^\]]+)\]\([^)]*\)/',
            '/\*\*(.+?)\*\*/',
            '#^\s*</?[A-Za-z][^>]*>\s*$#m',
            '#</?(?:summary|details|strong|a|br)\b[^>]*>#',
            '/^\|[\s|:-]+\|\s*$/m',
            "/\n{3,}/",
        ], ['', '$1', '', '$1', '$1', '', '', '', "\n\n"], $markdown);

        return trim($markdown);
    }
}
