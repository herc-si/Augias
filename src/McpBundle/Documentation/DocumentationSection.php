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

/**
 * One section of a page of the user documentation: what is under one heading.
 */
final readonly class DocumentationSection
{
    public function __construct(
        /** The page's title. */
        public string $page,
        /** The section's heading; the page's title for its introduction. */
        public string $heading,
        /** Where it is published, down to the heading. */
        public string $url,
        public string $text,
        /** Searched, not shown: the page's description, for its introduction. */
        public string $description = '',
    ) {
    }
}
