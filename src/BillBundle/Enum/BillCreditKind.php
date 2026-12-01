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
 * How a supplier's credit note is used — the accounts-payable mirror of
 * {@see \Augias\InvoiceBundle\Enum\AllocationKind}.
 *
 * Not presentational: under cash-basis books an offset corrects itself — the
 * purchase is simply paid less — while a refund is money coming back, which
 * the books have to record on its own.
 */
enum BillCreditKind: string
{
    /** Set against what is still owed on a purchase from the same supplier. */
    case Offset = 'offset';

    /** Paid back by the supplier. Money came in. */
    case Refund = 'refund';

    public function translationKey(): string
    {
        return 'bill.credit.kind.' . $this->value;
    }

    public function movesMoney(): bool
    {
        return self::Refund === $this;
    }
}
