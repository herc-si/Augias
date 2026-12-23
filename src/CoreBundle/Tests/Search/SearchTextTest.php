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

namespace Augias\CoreBundle\Tests\Search;

use Augias\CoreBundle\Search\SearchText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchText::class)]
final class SearchTextTest extends TestCase
{
    public function testCaseAccentsAndLigaturesAreFolded(): void
    {
        self::assertSame('electricite', SearchText::fold('ÉLECTRICITÉ'));
        self::assertSame('coeur garcon', SearchText::fold('Cœur garçon'));
    }

    public function testAnAccentTypedApartIsFoldedToo(): void
    {
        self::assertSame('temoin', SearchText::fold("te\u{301}moin"));
    }

    public function testTheWildcardsOfLikeAreCharactersToFind(): void
    {
        self::assertSame('%10!%!_!!%', SearchText::contains('10%_!'));
    }
}
