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

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\ElectronicInvoicingBundle\Provider\ReportedInvoice;
use Augias\ElectronicInvoicingBundle\Provider\ReportedPayment;
use Augias\InvoiceBundle\Entity\BaseInvoice;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteAllocation;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Augias\QuoteBundle\Entity\Quote;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Calculator\Result\TaxSummaryRow;
use Augias\TaxBundle\Calculator\TaxCalculatorInterface;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Enum\TaxCategory;
use Augias\TaxBundle\Enum\TaxDirection;
use Augias\TaxBundle\Enum\TaxType;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use function array_any;
use function array_filter;
use function array_keys;
use function array_values;
use function in_array;
use function mb_strtoupper;
use function mb_substr;
use function preg_replace;
use function strlen;
use function strtoupper;
use function substr;
use function trim;

/**
 * What e-reporting declares for a sale to a business abroad, read off the
 * invoice (CGI art. 290, I-1°; BOI-TVA-DECLA-20-30-50-10).
 *
 * In scope: services and goods sold to a business established outside the
 * territory of French VAT, exports included. Guadeloupe, Martinique and
 * Réunion are inside it. French Guiana, Mayotte and the other overseas
 * territories are outside. Monaco counts as France, but its businesses that
 * have no SIREN cannot be sent an electronic invoice: reported too.
 *
 * The platform stores whatever it is given, wrong totals included (sandbox,
 * 08/12/2026): what the administration would refuse is refused here.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Manager\ForeignSaleBuilderTest
 */
final readonly class ForeignSaleBuilder
{
    /** Where French VAT applies. */
    public const array FRENCH_VAT_TERRITORY = ['FR', 'GP', 'MQ', 'RE'];

    public const array EUROPEAN_UNION = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    public const string MONACO = 'MC';

    /** The word the law asks for, whatever the language of the document. */
    private const string REVERSE_CHARGE = 'Autoliquidation';

    private const string SCHEME_EUROPEAN_UNION = '0223';

    private const string SCHEME_OUTSIDE_UNION = '0227';

    public function __construct(
        private TaxCalculatorInterface $taxCalculator,
        private SystemConfig $systemConfig,
        private TaxIdentifierRepository $taxIdentifiers,
        private ReportDataBuilder $reportData,
    ) {
    }

    /**
     * A business with an address abroad and none in France. One with a SIREN
     * is invoiced electronically, wherever its address is.
     */
    public function isBusinessAbroad(?Client $client): bool
    {
        return $client instanceof Client
            && $client->isCompany()
            && null !== $this->country($client)
            && null === $this->identifier($client->getTaxIdentifiers(), TaxIdentifierType::SIREN)
            && null === $this->identifier($client->getTaxIdentifiers(), TaxIdentifierType::SIRET);
    }

    /**
     * @throws ForeignSaleException
     */
    public function invoice(Invoice | CreditNote $document): ?ReportedInvoice
    {
        $client = $document->getClient();
        $country = $client instanceof Client ? $this->country($client) : null;

        if (! $client instanceof Client || null === $country) {
            return null;
        }

        $own = $this->taxIdentifiers->findCompanyIdentifiers($document->getCompany()->getId());
        $siren = substr($this->identifier($own, TaxIdentifierType::SIREN) ?? $this->identifier($own, TaxIdentifierType::SIRET) ?? '', 0, 9);

        if (9 !== strlen($siren)) {
            throw new ForeignSaleException('einvoicing.ereporting.abroad.missing_siren');
        }

        $vatNumber = $this->identifier($own, TaxIdentifierType::VAT_NUMBER);
        $content = $this->content($document, $country, $vatNumber);

        // Nothing but disbursements or text: no sale to report.
        if ([] === $content['lines']) {
            return null;
        }

        $currency = $client->getCurrencyCode() ?? 'EUR';

        if ('EUR' !== $currency && ! $content['tax']->isZero()) {
            throw new ForeignSaleException('einvoicing.ereporting.abroad.vat_not_in_euros');
        }

        [$buyerId, $scheme, $buyerVatNumber] = $this->party($client, $country, 'einvoicing.ereporting.abroad.missing_client_vat_number');
        $credited = $document instanceof CreditNote ? $document->getCreditedInvoice() : null;
        $due = $document instanceof Invoice ? $document->getDue() : null;

        return new ReportedInvoice(
            number: $this->number($document),
            date: $this->date($document),
            type: match (true) {
                $document instanceof CreditNote => '381',
                $document->isDeposit() => '386',
                default => '380',
            },
            currency: $currency,
            goodsOnly: $content['goodsOnly'],
            vatOnDebits: $document->isVatOnDebits(),
            sellerSiren: $siren,
            sellerVatNumber: $vatNumber,
            buyerCountry: $country,
            buyerId: $buyerId,
            buyerIdScheme: $scheme,
            buyerVatNumber: $buyerVatNumber,
            taxExclusiveAmount: $content['taxable']->__toString(),
            taxTotal: $content['tax']->__toString(),
            subtotals: $content['subtotals'],
            lines: $content['lines'],
            allowances: $content['allowances'],
            dueDate: null === $due ? null : DateTimeImmutable::createFromInterface($due),
            deliveryDate: $document instanceof Invoice && $document->hasDistinctDeliveryDate() ? DateTimeImmutable::createFromInterface($document->getSupplyDate()) : null,
            creditedNumber: true === $credited?->isNumbered() ? $credited->getInvoiceId() : null,
            creditedDate: true === $credited?->isNumbered() ? DateTimeImmutable::createFromInterface($credited->getInvoiceDate()) : null,
        );
    }

    /**
     * Money received, for services charged with French VAT that falls due on
     * payment. Null in the ordinary case: the client accounts for the VAT
     * itself, and its payments are not reported.
     */
    public function payment(Payment $payment): ?ReportedPayment
    {
        return $this->taxed($this->reportData->payment($payment));
    }

    public function refund(CreditNoteAllocation $allocation): ?ReportedPayment
    {
        return $this->taxed($this->reportData->refund($allocation));
    }

    public function number(Invoice | CreditNote $document): string
    {
        return $document instanceof CreditNote ? $document->getCreditNoteId() : $document->getInvoiceId();
    }

    public function date(Invoice | CreditNote $document): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($document instanceof CreditNote ? $document->getCreditNoteDate() : $document->getInvoiceDate());
    }

    private function taxed(?ReportedPayment $payment): ?ReportedPayment
    {
        $amounts = array_filter($payment->amounts ?? [], static fn (string $rate): bool => ! BigDecimal::of($rate)->isZero(), ARRAY_FILTER_USE_KEY);

        return null === $payment || [] === $amounts ? null : new ReportedPayment($payment->date, $payment->currency, $amounts);
    }

    /** The client's country when it is abroad; null in France, or when no address says. */
    public function country(Client $client): ?string
    {
        $abroad = null;

        foreach ($client->getAddresses() as $address) {
            $country = strtoupper(trim((string) $address->getCountry()));

            if (in_array($country, self::FRENCH_VAT_TERRITORY, true)) {
                return null;
            }

            $abroad ??= '' === $country ? null : $country;
        }

        return $abroad;
    }

    /**
     * Rule G2.19: a VAT number inside the Union, the country and the first
     * sixteen characters of the name outside it. A client, or a supplier.
     *
     * @param string $missingVatNumber why it cannot be reported, said when a business of the Union has no VAT number
     *
     * @return array{0: string, 1: string, 2: ?string} id, scheme, VAT number
     *
     * @throws ForeignSaleException
     */
    public function party(Client $client, string $country, string $missingVatNumber): array
    {
        $vatNumber = $this->identifier($client->getTaxIdentifiers(), TaxIdentifierType::VAT_NUMBER);

        if (null !== $vatNumber && (self::MONACO === $country || in_array($country, self::EUROPEAN_UNION, true))) {
            return [$vatNumber, self::SCHEME_EUROPEAN_UNION, $vatNumber];
        }

        if (in_array($country, self::EUROPEAN_UNION, true)) {
            throw new ForeignSaleException($missingVatNumber);
        }

        return [$country . mb_strtoupper(trim(mb_substr(trim((string) $client->getName()), 0, 16))), self::SCHEME_OUTSIDE_UNION, null];
    }

    /**
     * The lines sold, the discounts and the VAT breakdown. The totals are the
     * sum of the rounded breakdown: the administration allows them one cent
     * of difference (rule G1.53).
     *
     * @return array{
     *     lines: list<array{name: string, quantity: string, unit: string, price: string}>,
     *     allowances: list<array{amount: string, category: string, rate: string}>,
     *     subtotals: list<array{category: string, rate: string, taxable: string, tax: string, reason: ?string, reasonCode: ?string}>,
     *     taxable: BigDecimal,
     *     tax: BigDecimal,
     *     goodsOnly: bool,
     * }
     */
    private function content(Invoice | CreditNote $document, string $country, ?string $vatNumber): array
    {
        $result = $this->taxCalculator->calculate($document);
        $documentLines = array_values($document->getLines()->toArray());
        $exempt = $this->systemConfig->isVatExempt($document->getCompany());
        $documentTax = null;

        foreach ($result->invoiceLevelBreakdown->taxRows as $row) {
            if (TaxDirection::Additive === $row->direction && TaxType::FlatRate !== $row->type) {
                $documentTax = $row;

                break;
            }
        }

        /** @var array<string, array{category: string, rate: string, net: BigDecimal, taxable: BigDecimal, tax: BigDecimal, reason: ?string, reasonCode: ?string}> $groups */
        $groups = [];
        $lines = [];
        $goodsOnly = true;

        foreach ($result->lineBreakdowns as $index => $breakdown) {
            $line = $documentLines[$index] ?? null;

            if (null === $line || $line->isDisbursement() || $line->isNote()) {
                continue;
            }

            $goodsOnly = $goodsOnly && SupplyType::Goods === $breakdown->supplyType;
            $ownTax = $line->getTaxes()->first();
            $rate = BigDecimal::zero();
            $tax = BigDecimal::zero();
            $category = false === $ownTax ? null : $ownTax->getCategorySnapshot();

            foreach ($breakdown->taxRows as $row) {
                if (TaxDirection::Additive === $row->direction) {
                    $rate = BigDecimal::of($row->rate);
                    $tax = $row->amount;

                    break;
                }
            }

            // A rate set on the whole document: the line's share of it.
            if (false === $ownTax && null !== $documentTax) {
                $category = $documentTax->category;
                $rate = BigDecimal::of($documentTax->rate);
                $tax = $result->taxableTotal->isPositive()
                    ? $documentTax->amount->multipliedBy($breakdown->taxableAmount)->dividedBy($result->taxableTotal, 10, RoundingMode::HalfEven)
                    : BigDecimal::zero();
            }

            $rate = $rate->toScale(2, RoundingMode::HalfEven)->__toString();
            [$code, $reason, $reasonCode] = $exempt
                ? $this->franchise($document, $vatNumber)
                : $this->category($category, '0.00' === $rate, $breakdown->supplyType, $country);
            $key = $code . '|' . $rate;
            $groups[$key] ??= ['category' => $code, 'rate' => $rate, 'net' => BigDecimal::zero(), 'taxable' => BigDecimal::zero(), 'tax' => BigDecimal::zero(), 'reason' => $reason, 'reasonCode' => $reasonCode];
            $groups[$key]['net'] = $groups[$key]['net']->plus($breakdown->lineSubtotal);
            $groups[$key]['taxable'] = $groups[$key]['taxable']->plus($breakdown->taxableAmount);
            $groups[$key]['tax'] = $groups[$key]['tax']->plus($tax);

            $quantity = $line->getQty()->toBigDecimal();
            $lines[] = [
                'name' => mb_substr(trim((string) $line->getDescription()), 0, 255),
                'quantity' => $quantity->toScale(4, RoundingMode::HalfEven)->__toString(),
                'unit' => $line->getUnit()->unCode(),
                'price' => $breakdown->lineSubtotal->dividedBy($quantity->isZero() ? 100 : $quantity->multipliedBy(100), 6, RoundingMode::HalfEven)->__toString(),
            ];
        }

        $subtotals = [];
        $allowances = [];
        $totalTaxable = BigDecimal::zero()->toScale(2);
        $totalTax = BigDecimal::zero()->toScale(2);

        foreach ($groups as $group) {
            $taxable = self::major($group['taxable']);
            $tax = self::major($group['tax']);
            $allowance = self::major($group['net'])->minus($taxable);
            $totalTaxable = $totalTaxable->plus($taxable);
            $totalTax = $totalTax->plus($tax);

            if ($allowance->isPositive()) {
                $allowances[] = ['amount' => $allowance->__toString(), 'category' => $group['category'], 'rate' => $group['rate']];
            }

            $subtotals[] = [
                'category' => $group['category'],
                'rate' => $group['rate'],
                'taxable' => $taxable->__toString(),
                'tax' => $tax->__toString(),
                'reason' => $group['reason'],
                'reasonCode' => $group['reasonCode'],
            ];
        }

        return ['lines' => $lines, 'allowances' => $allowances, 'subtotals' => $subtotals, 'taxable' => $totalTaxable, 'tax' => $totalTax, 'goodsOnly' => $goodsOnly];
    }

    /**
     * Rule G1.102: "E" needs the seller's VAT number, which a company in
     * franchise does not always have; "Z" is what it may use without one.
     *
     * @return array{0: string, 1: ?string, 2: ?string} code, reason, reason code
     */
    private function franchise(Invoice | CreditNote $document, ?string $vatNumber): array
    {
        return null === $vatNumber
            ? ['Z', null, null]
            : ['E', $this->systemConfig->vatExemptMention($document->getCompany()), $this->systemConfig->vatExemptGround($document->getCompany())->vatexCode()];
    }

    /**
     * A line with no VAT rarely says why. Abroad, what was sold and where to
     * does: an intra-Community supply or an export for goods; for services,
     * VAT the client accounts for inside the Union, none outside it.
     *
     * @return array{0: string, 1: ?string, 2: ?string} code, reason, reason code
     */
    private function category(?TaxCategory $category, bool $untaxed, SupplyType $type, string $country): array
    {
        if (! $untaxed) {
            return ['S', null, null];
        }

        $inUnion = in_array($country, self::EUROPEAN_UNION, true);
        $reverseCharge = ['AE', self::REVERSE_CHARGE, 'VATEX-EU-AE'];
        $outOfScope = ['O', 'Non soumis à la TVA française', 'VATEX-EU-O'];

        return match (true) {
            TaxCategory::ReverseCharge === $category => $reverseCharge,
            TaxCategory::OutOfScope === $category => $outOfScope,
            TaxCategory::Exempt === $category => ['E', 'Exonération de TVA', null],
            self::MONACO === $country => ['Z', null, null],
            SupplyType::Goods === $type => $inUnion
                ? ['K', 'Livraison intracommunautaire', 'VATEX-EU-IC']
                : ['G', 'Exportation hors Union européenne', 'VATEX-EU-G'],
            default => $inUnion ? $reverseCharge : $outOfScope,
        };
    }

    /**
     * What the document itself has to print about the VAT it does not charge
     * (CGI, ann. II, art. 242 nonies A, I-12° and 13°), for the lines without
     * any. The same reading as what is declared above, so that the invoice and
     * the declaration never tell two stories.
     *
     * Nothing for a rate marked exempt: only the company knows on what ground.
     *
     * @return list<string>
     */
    public function mentions(BaseInvoice | Quote $document): array
    {
        $client = $document->getClient();

        // The current company's: the sample documents of the previews have none.
        if ($this->systemConfig->isVatExempt()) {
            return [];
        }

        $country = $client instanceof Client && $this->isBusinessAbroad($client) ? $this->country($client) : null;
        $result = $this->taxCalculator->calculate($document);
        $charged = array_any($result->invoiceLevelBreakdown->taxRows, static fn (TaxSummaryRow $row): bool => TaxDirection::Additive === $row->direction && TaxType::FlatRate !== $row->type && ! BigDecimal::of($row->rate)->isZero());
        $lines = array_values($document->getLines()->toArray());
        $mentions = [];

        foreach ($result->lineBreakdowns as $index => $breakdown) {
            $line = $lines[$index] ?? null;

            if (null === $line || $line->isDisbursement() || $line->isNote()) {
                continue;
            }

            $ownTax = $line->getTaxes()->first();
            $category = false === $ownTax ? null : $ownTax->getCategorySnapshot();

            if (TaxCategory::ReverseCharge === $category) {
                $mentions[self::REVERSE_CHARGE] = true;

                continue;
            }

            $untaxed = ! array_any($breakdown->taxRows, static fn (TaxSummaryRow $row): bool => TaxDirection::Additive === $row->direction && ! BigDecimal::of($row->rate)->isZero());

            if (null === $country || ! $untaxed || (false === $ownTax && $charged)) {
                continue;
            }

            [$code] = $this->category($category, true, $breakdown->supplyType, $country);
            $mention = match ($code) {
                'AE' => self::REVERSE_CHARGE . ' : TVA non applicable, article 259, 1° du CGI',
                'O' => 'TVA non applicable, article 259, 1° du CGI',
                'K' => 'Exonération de TVA, article 262 ter, I du CGI',
                'G' => 'Exonération de TVA, article 262, I du CGI',
                default => null,
            };

            if (null !== $mention) {
                $mentions[$mention] = true;
            }
        }

        return array_keys($mentions);
    }

    /**
     * @param iterable<TaxIdentifier> $identifiers
     */
    public function identifier(iterable $identifiers, string $label): ?string
    {
        foreach ($identifiers as $identifier) {
            $value = strtoupper((string) preg_replace('/[\s.\-]+/', '', (string) $identifier->getValue()));

            if ($label === $identifier->getLabel() && '' !== $value) {
                return $value;
            }
        }

        return null;
    }

    /** Minor units to a two-decimal amount. */
    private static function major(BigDecimal $minor): BigDecimal
    {
        return $minor->dividedBy(100, 2, RoundingMode::HalfEven);
    }
}
