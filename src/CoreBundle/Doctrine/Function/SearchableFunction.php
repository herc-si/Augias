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

namespace Augias\CoreBundle\Doctrine\Function;

use Augias\CoreBundle\Doctrine\Middleware\SqliteSearchableMiddleware;
use Augias\CoreBundle\Search\SearchText;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;
use function array_keys;
use function implode;
use function mb_strtoupper;
use function sprintf;

/**
 * SEARCHABLE(field): the text in lower case and without accents, to compare
 * with SearchText::contains(). Written with what each database has:
 * PostgreSQL's unaccent is an extension the application may not install.
 */
final class SearchableFunction extends FunctionNode
{
    private Node $field;

    public function getSql(SqlWalker $sqlWalker): string
    {
        $sql = $this->field->dispatch($sqlWalker);
        $platform = $sqlWalker->getConnection()->getDatabasePlatform();

        if ($platform instanceof SQLitePlatform) {
            return sprintf('%s(%s)', SqliteSearchableMiddleware::FUNCTION_NAME, $sql);
        }

        $replacements = SearchText::LIGATURES;

        if ($platform instanceof PostgreSQLPlatform) {
            $from = implode('', array_keys(SearchText::LETTERS));
            $to = implode('', SearchText::LETTERS);
            $sql = sprintf("TRANSLATE(%s, '%s', '%s')", $sql, $from . mb_strtoupper($from), $to . $to);
        } else {
            $replacements += SearchText::LETTERS;
        }

        foreach ($replacements as $letter => $plain) {
            $sql = sprintf("REPLACE(REPLACE(%s, '%s', '%s'), '%s', '%s')", $sql, $letter, $plain, mb_strtoupper($letter), $plain);
        }

        return sprintf('LOWER(%s)', $sql);
    }

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        $this->field = $parser->StringPrimary();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}
