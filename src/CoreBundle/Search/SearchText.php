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

namespace Augias\CoreBundle\Search;

use Augias\CoreBundle\Doctrine\Function\SearchableFunction;
use Normalizer;
use function mb_strtolower;
use function strtr;

/**
 * What is typed in a search box, made comparable: "temoin" finds "Témoin"
 * and the other way round, whatever the case. The columns are folded the same
 * way by the SEARCHABLE() function of DQL.
 *
 * @see SearchableFunction
 * @see \Augias\CoreBundle\Tests\Search\SearchTextTest
 */
final class SearchText
{
    /**
     * Lower-case letters and what they are looked up as. The capitals are
     * derived: neither SQLite nor PostgreSQL's C locale lower-cases them.
     */
    public const array LETTERS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'ç' => 'c',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ý' => 'y', 'ÿ' => 'y',
    ];

    public const array LIGATURES = ['œ' => 'oe', 'æ' => 'ae'];

    public static function fold(string $text): string
    {
        // Some systems type "é" as an "e" followed by its accent.
        $composed = Normalizer::normalize($text, Normalizer::FORM_C);

        return strtr(mb_strtolower($composed === false ? $text : $composed), self::LETTERS + self::LIGATURES);
    }

    /**
     * The LIKE pattern finding $text anywhere, to compare with SEARCHABLE(field)
     * and ESCAPE '!'. LIKE has its own wildcards: a "%" typed is a character to
     * find. Escaped with "!" rather than a backslash, which MySQL also reads as
     * the escape character of the string literal itself.
     */
    public static function contains(string $text): string
    {
        return '%' . strtr(self::fold($text), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
