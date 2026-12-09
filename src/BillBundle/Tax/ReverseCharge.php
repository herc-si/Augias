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

namespace Augias\BillBundle\Tax;

use Augias\BillBundle\Entity\Bill;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use function in_array;

/**
 * The VAT the company accounts for itself on a purchase from a business
 * established abroad that charged none: it is due by the buyer, and
 * deductible by it on the same return (CGI art. 283-1 and 283-2 for
 * services and goods, art. 256 bis for goods bought in the Union).
 *
 * Not on an import, which goes through customs; not from Monaco, where
 * French VAT applies and the supplier charges it; not when the supplier did
 * charge VAT.
 *
 * @see \Augias\BillBundle\Tests\Tax\ReverseChargeTest
 */
final readonly class ReverseCharge
{
    public const string STANDARD_RATE = '20';

    /** French VAT rates: mainland, Corsica, and Guadeloupe, Martinique and Réunion. */
    public const array RATES = ['20', '13', '10', '8.5', '5.5', '2.1', '1.75', '1.05', '0.9'];

    /** Bought in the Union: an intra-Community acquisition (CA3, line 03). */
    public const string ACQUISITION = 'intra_eu_acquisition';

    /** Any other purchase the buyer accounts for (CA3, lines 2A and 3B). */
    public const string SERVICES = 'reverse_charge';

    public function __construct(
        private ForeignSaleBuilder $foreignSales,
    ) {
    }

    public function applies(Bill $bill): bool
    {
        if (! $bill->hasSupplier() || ! $this->foreignSales->isBusinessAbroad($bill->getSupplier())) {
            return false;
        }

        $tax = $bill->getTaxAmount();

        if (null !== $tax && ! $tax->isZero()) {
            return false;
        }

        $country = $this->foreignSales->country($bill->getSupplier());

        return null !== $country
            && ForeignSaleBuilder::MONACO !== $country
            && (SupplyType::Goods !== $bill->getSupplyType() || in_array($country, ForeignSaleBuilder::EUROPEAN_UNION, true));
    }

    /**
     * Owed by a company in franchise en base too: services, which make the
     * buyer liable whatever it is (CGI art. 283-2). Not goods bought in the
     * Union, taxed only past 10 000 € a year of such purchases (art. 256 bis
     * I-2°), a threshold Augias does not follow.
     */
    public function appliesUnderFranchise(Bill $bill): bool
    {
        return SupplyType::Goods !== $bill->getSupplyType() && $this->applies($bill);
    }

    /** What it goes under on the return. */
    public function category(Bill $bill): string
    {
        return SupplyType::Goods === $bill->getSupplyType() ? self::ACQUISITION : self::SERVICES;
    }

    public function rate(Bill $bill): string
    {
        $rate = $bill->getReverseChargeRate();

        return null !== $rate && in_array($rate, self::RATES, true) ? $rate : self::STANDARD_RATE;
    }

    /** Minor units, on the purchase's net amount, positive on a credit note too. */
    public function tax(Bill $bill): BigInteger
    {
        return $bill->getNetAmount()->toBigDecimal()
            ->multipliedBy($this->rate($bill))
            ->dividedBy(100, 0, RoundingMode::HalfUp)
            ->toBigInteger();
    }
}
