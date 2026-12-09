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
 * One purchase, or one supplier's credit note, from a business established
 * abroad, which the company declares as the buyer (CGI art. 290, I-3°): the
 * supplier's document as it reads, without its lines, which are not asked
 * for a purchase (BOI-TVA-DECLA-20-30-50-20 § 70). Amounts in major units,
 * as decimals, positive on a credit note too: its type says which way it goes.
 */
final readonly class ReportedPurchase
{
    /**
     * @param list<array{category: string, rate: string, taxable: string, tax: string}> $subtotals by VAT category and rate
     */
    public function __construct(
        /** The supplier's own number. */
        public string $number,
        public DateTimeImmutable $date,
        /** UNTDID 1001: 380 invoice, 381 credit note. */
        public string $type,
        public string $currency,
        public bool $goodsOnly,
        public bool $vatOnDebits,
        public string $sellerCountry,
        public string $sellerId,
        /** ISO 6523: 0223 a VAT number of the Union, 0227 a business outside it. */
        public string $sellerIdScheme,
        public ?string $sellerVatNumber,
        public string $buyerSiren,
        public ?string $buyerVatNumber,
        public string $taxExclusiveAmount,
        /** In euros whatever the currency of the purchase. */
        public string $taxTotal,
        public array $subtotals,
        public ?DateTimeImmutable $dueDate = null,
        public ?string $creditedNumber = null,
        public ?DateTimeImmutable $creditedDate = null,
    ) {
    }
}
