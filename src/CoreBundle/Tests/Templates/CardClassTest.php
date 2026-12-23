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

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use function dirname;
use function preg_match_all;

/**
 * The platform's card writes a class it is given in a first class attribute,
 * and "card" in a second one the browser ignores: the card loses its frame.
 * A margin goes on a div around it.
 */
final class CardClassTest extends TestCase
{
    public function testNoCardIsGivenAClass(): void
    {
        $root = dirname(__DIR__, 4);
        $found = [];

        foreach (new Finder()->files()->in([$root . '/src', $root . '/templates'])->name('*.twig') as $template) {
            if (preg_match_all('/<twig:Ui:Card\b[^>]*\sclass=[^>]*>/', $template->getContents(), $matches) > 0) {
                $found[$template->getRelativePathname()] = $matches[0];
            }
        }

        self::assertSame([], $found, 'The card would lose its frame: put the class on a div around it.');
    }
}
