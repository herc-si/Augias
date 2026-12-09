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

namespace Augias\ElectronicInvoicingBundle\Manager;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Tax\ReverseCharge;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\ElectronicInvoicingBundle\Provider\ReportedPurchase;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use function in_array;
use function strlen;
use function substr;
use function trim;

/**
 * What e-reporting declares for a purchase from a business established
 * abroad, read off the purchase as it was entered (CGI art. 290, I-3°;
 * BOI-TVA-DECLA-20-30-50-10 § 60): goods bought inside the Union, and
 * services. Imports are left out (same §), and so are goods from outside
 * the Union, which come in as imports. The company declares as the buyer;
 * the money paid is not reported.
 *
 * The supplier's document is declared as it reads, without its lines (not
 * asked for a purchase, BOI-TVA-DECLA-20-30-50-20 § 70): no VAT on it, the
 * buyer accounting for it — "K" for goods from the Union, "AE" otherwise —
 * or the French VAT a supplier registered in France charged, at the rate
 * its amounts give.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Manager\ForeignPurchaseBuilderTest
 */
final readonly class ForeignPurchaseBuilder
{
    private const array NOT_HANDED_OVER = [BillStatus::Draft, BillStatus::Cancelled];

    public function __construct(
        private ForeignSaleBuilder $foreignSales,
        private TaxIdentifierRepository $taxIdentifiers,
    ) {
    }

    /**
     * A purchase to declare: validated, from a business abroad, and not
     * received through the platform, which declares those itself.
     */
    public function concerns(Bill $bill): bool
    {
        return ! in_array($bill->getStatus(), self::NOT_HANDED_OVER, true)
            && null === $bill->getElectronicInvoiceReceipt()
            && $bill->hasSupplier()
            && $this->foreignSales->isBusinessAbroad($bill->getSupplier());
    }

    /**
     * Goods from outside the Union, which come in through customs and are
     * not declared — or a supplier with no country to tell.
     */
    public function isImport(Bill $bill): bool
    {
        $country = $this->foreignSales->country($bill->getSupplier());

        return null === $country
            || (SupplyType::Goods === $bill->getSupplyType() && ! in_array($country, ForeignSaleBuilder::EUROPEAN_UNION, true) && ForeignSaleBuilder::MONACO !== $country);
    }

    /**
     * Null for what is not declared: an import.
     *
     * @throws ForeignSaleException
     */
    public function purchase(Bill $bill): ?ReportedPurchase
    {
        if ($this->isImport($bill)) {
            return null;
        }

        $supplier = $bill->getSupplier();
        $country = (string) $this->foreignSales->country($supplier);
        $inUnion = in_array($country, ForeignSaleBuilder::EUROPEAN_UNION, true);
        $goods = SupplyType::Goods === $bill->getSupplyType();

        $own = $this->taxIdentifiers->findCompanyIdentifiers($bill->getCompany()->getId());
        $siren = substr($this->foreignSales->identifier($own, TaxIdentifierType::SIREN) ?? $this->foreignSales->identifier($own, TaxIdentifierType::SIRET) ?? '', 0, 9);

        if (9 !== strlen($siren)) {
            throw new ForeignSaleException('einvoicing.ereporting.abroad.missing_siren');
        }

        $number = trim((string) $bill->getBillNumber());
        $date = $bill->getIssueDate() ?? $bill->getReceivedDate();

        if ('' === $number || null === $date) {
            throw new ForeignSaleException('einvoicing.ereporting.purchases_abroad.missing_number');
        }

        $net = self::major($bill->getNetAmount()->toBigDecimal());
        $tax = self::major(($bill->getTaxAmount() ?? BigDecimal::zero())->toBigDecimal());

        if (! $tax->isZero() && 'EUR' !== $bill->getCurrencyCode()) {
            throw new ForeignSaleException('einvoicing.ereporting.abroad.vat_not_in_euros');
        }

        [$category, $rate] = $tax->isZero()
            ? [$goods && $inUnion ? 'K' : 'AE', '0.00']
            : ['S', $this->rate($net, $tax)];

        [$sellerId, $scheme, $sellerVatNumber] = $this->foreignSales->party($supplier, $country, 'einvoicing.ereporting.purchases_abroad.missing_supplier_vat_number');
        $credited = $bill->isCreditNote() ? $bill->getCreditedBill() : null;
        $creditedNumber = trim((string) $credited?->getBillNumber());

        return new ReportedPurchase(
            number: $number,
            date: $date,
            type: $bill->isCreditNote() ? '381' : '380',
            currency: $bill->getCurrencyCode(),
            goodsOnly: $goods,
            vatOnDebits: $bill->isSupplierVatOnDebits(),
            sellerCountry: $country,
            sellerId: $sellerId,
            sellerIdScheme: $scheme,
            sellerVatNumber: $sellerVatNumber,
            buyerSiren: $siren,
            buyerVatNumber: $this->foreignSales->identifier($own, TaxIdentifierType::VAT_NUMBER),
            taxExclusiveAmount: $net->__toString(),
            taxTotal: $tax->__toString(),
            subtotals: [['category' => $category, 'rate' => $rate, 'taxable' => $net->__toString(), 'tax' => $tax->__toString()]],
            dueDate: $bill->isCreditNote() ? null : $bill->getDueDate(),
            creditedNumber: '' === $creditedNumber ? null : $creditedNumber,
            creditedDate: '' === $creditedNumber ? null : ($credited?->getIssueDate() ?? $credited?->getReceivedDate()),
        );
    }

    /**
     * One figure of VAT is entered on a purchase, not a rate: the French rate
     * it comes to, within the cents a supplier's rounding of several lines
     * can leave.
     *
     * @throws ForeignSaleException
     */
    private function rate(BigDecimal $net, BigDecimal $tax): string
    {
        foreach (ReverseCharge::RATES as $rate) {
            $expected = $net->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HalfEven);
            $tolerance = BigDecimal::of('0.01')->plus($expected->multipliedBy('0.002'));

            if ($expected->minus($tax)->abs()->isLessThanOrEqualTo($tolerance)) {
                return BigDecimal::of($rate)->toScale(2)->__toString();
            }
        }

        throw new ForeignSaleException('einvoicing.ereporting.purchases_abroad.rate_unknown');
    }

    /** Minor units to a two-decimal amount. */
    private static function major(BigDecimal $minor): BigDecimal
    {
        return $minor->dividedBy(100, 2, RoundingMode::HalfEven);
    }
}
