<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\AccountingBundle\Bank;

use Augias\AccountingBundle\Enum\TaxHeading;

/**
 * How a bank line can be written in the books of a liberal profession: the
 * headings it may take, and what the last line of the same party was.
 */
final readonly class LineFiling
{
    /**
     * @param list<TaxHeading> $headings
     */
    public function __construct(
        public array $headings,
        public ?TaxHeading $heading,
        public string $counterparty,
    ) {
    }
}
