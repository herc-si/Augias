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

namespace Augias\BillBundle\Import;

use Augias\BillBundle\Entity\Bill;

/**
 * What an import gave: a new draft, or the purchase this invoice already is.
 */
final readonly class ImportedBill
{
    public function __construct(
        public Bill $bill,
        public bool $alreadyRecorded = false,
    ) {
    }
}
