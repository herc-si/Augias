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

namespace Augias\ElectronicInvoicingBundle\Provider;

use DateTimeImmutable;

/**
 * One invoice or credit note to a business abroad: e-reporting declares
 * these one by one, where sales to private individuals are added up (block
 * 10.1 of the tax administration's format). Amounts in major units, as
 * decimals, positive on a credit note too: its type says which way it goes.
 */
final readonly class ReportedInvoice
{
    /**
     * @param list<array{category: string, rate: string, taxable: string, tax: string, reason: ?string, reasonCode: ?string}> $subtotals  by VAT category and rate
     * @param list<array{name: string, quantity: string, unit: string, price: string}>                                        $lines
     * @param list<array{amount: string, category: string, rate: string}>                                                     $allowances discounts on the whole document
     */
    public function __construct(
        public string $number,
        public DateTimeImmutable $date,
        /** UNTDID 1001: 380 invoice, 381 credit note, 386 deposit invoice. */
        public string $type,
        public string $currency,
        public bool $goodsOnly,
        public bool $vatOnDebits,
        public string $sellerSiren,
        public ?string $sellerVatNumber,
        public string $buyerCountry,
        public string $buyerId,
        /** ISO 6523: 0223 a VAT number of the Union, 0227 a business outside it. */
        public string $buyerIdScheme,
        public ?string $buyerVatNumber,
        public string $taxExclusiveAmount,
        /** In euros whatever the currency of the invoice. */
        public string $taxTotal,
        public array $subtotals,
        public array $lines,
        public array $allowances = [],
        public ?DateTimeImmutable $dueDate = null,
        public ?DateTimeImmutable $deliveryDate = null,
        public ?string $creditedNumber = null,
        public ?DateTimeImmutable $creditedDate = null,
    ) {
    }
}
