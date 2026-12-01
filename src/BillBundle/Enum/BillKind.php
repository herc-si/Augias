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

namespace Augias\BillBundle\Enum;

/**
 * What a document received from a supplier is: a purchase to pay, or a credit
 * note that takes some of one back.
 *
 * A credit note is kept as a {@see \Augias\BillBundle\Entity\Bill} of its own
 * kind rather than as a separate record: it comes the same ways (received
 * electronically, imported, typed in), from the same supplier, with a document
 * to keep, and belongs in the same list and the same books. What differs is
 * what it does — it is set against a purchase, or paid back — not what it is.
 */
enum BillKind: string
{
    case Invoice = 'invoice';

    case CreditNote = 'credit_note';

    public function translationKey(): string
    {
        return 'bill.kind.' . $this->value;
    }
}
