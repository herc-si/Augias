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

namespace Augias\CoreBundle\Search;

/**
 * @see \Augias\CoreBundle\Tests\Search\SearchResultTest
 */
final readonly class SearchResult
{
    public function __construct(
        public string $type,
        public string $id,
        public string $title,
        public string $subtitle,
        public string $url,
        public ?string $status = null,
        public ?string $meta = null,
        /** The status as the lists name it, to be translated. */
        public ?string $statusLabel = null,
        /** The colour the lists give it. */
        public ?string $statusColor = null,
    ) {
    }
}
