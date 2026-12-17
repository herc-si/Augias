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

namespace Augias\McpBundle\Mcp\Tool;

use Augias\McpBundle\Documentation\DocumentationSearch;
use Augias\McpBundle\Documentation\DocumentationSection;
use Augias\McpBundle\Mcp\Attribute\McpScopeRequired;
use Augias\McpBundle\Mcp\McpScopeGuard;
use Augias\McpBundle\Security\McpScope;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use function array_map;
use function implode;
use function in_array;
use function mb_strlen;
use function mb_substr;
use function sprintf;
use function trim;

/**
 * The user documentation, for « comment faire… ? »: the answer comes from the
 * pages, with their address, rather than from the model's memory of other
 * software.
 */
final readonly class DocumentationTools
{
    /** Four sections of it fit in what the built-in assistant shows its model. */
    private const int MAX_SECTION = 1_300;

    public function __construct(
        private DocumentationSearch $documentation,
        private McpScopeGuard $scopeGuard,
    ) {
    }

    /**
     * Search Augias's own user documentation.
     *
     * @param string $query    A few keywords, in the language searched ("avoir partiel", "relance automatique")
     * @param string $language "fr" (default) or "en"
     */
    #[McpTool(name: 'search_documentation', description: 'Search the Augias user documentation: how to do something in Augias, which screen or setting it is in, what a status or an option means. Query: 2 to 5 keywords, in the words of invoicing software (French unless language is "en"). Returns the best sections with their URL, to cite. Not for the company\'s own data.')]
    #[McpScopeRequired(McpScope::Read)]
    public function searchDocumentation(string $query, string $language = 'fr'): string
    {
        $this->scopeGuard->require(McpScope::Read);

        if (trim($query) === '') {
            throw new ToolCallException('query cannot be empty.');
        }

        if (! in_array($language, ['fr', 'en'], true)) {
            throw new ToolCallException('language must be "fr" or "en".');
        }

        $sections = $this->documentation->search($query, $language);

        if ($sections === []) {
            return 'The documentation has nothing on this. Try once more with other keywords (the name of the document, screen or setting); if that finds nothing either, say the documentation does not cover it, and do not answer from memory.';
        }

        return implode("\n\n---\n\n", array_map(self::shown(...), $sections));
    }

    private static function shown(DocumentationSection $section): string
    {
        return sprintf(
            "%s\nURL: %s\n%s",
            $section->heading === $section->page ? $section->page : $section->page . ' > ' . $section->heading,
            $section->url,
            mb_strlen($section->text) > self::MAX_SECTION ? mb_substr($section->text, 0, self::MAX_SECTION) . '…' : $section->text,
        );
    }
}
