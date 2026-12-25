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

namespace Augias\ElectronicInvoicingBundle\Provider\SuperPdp;

use const JSON_THROW_ON_ERROR;
use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Company\CompanyBankDetails;
use Augias\CoreBundle\Company\DocumentLanguage;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\CoreBundle\Pdf\Generator;
use Augias\CoreBundle\Templates\BillingTemplateChannel;
use Augias\CoreBundle\Templates\BillingTemplateResolver;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Calculator\Result\CalculationResult;
use Augias\TaxBundle\Calculator\Result\TaxSummaryRow;
use Augias\TaxBundle\Calculator\TaxCalculatorInterface;
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Enum\TaxCategory;
use Augias\TaxBundle\Enum\TaxDirection;
use Augias\TaxBundle\Enum\TaxType;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use horstoeko\zugferd\codelists\ZugferdInvoiceType;
use horstoeko\zugferd\codelists\ZugferdSchemeIdentifiers;
use horstoeko\zugferd\codelists\ZugferdVatCategoryCodes;
use horstoeko\zugferd\codelists\ZugferdVATExemptionReasonCode;
use horstoeko\zugferd\codelists\ZugferdVatTypeCodes;
use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdDocumentPdfBuilder;
use horstoeko\zugferd\ZugferdProfiles;
use JsonException;
use Twig\Environment;
use function array_values;
use function ctype_digit;
use function implode;
use function json_decode;
use function round;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * Builds a Factur-X document (a PDF/A-3 with an embedded CII XML, EN16931
 * profile) for an {@see Invoice}, ready to be uploaded to SUPER PDP.
 *
 * Reuses the same Twig template and mpdf renderer as the regular invoice PDF
 * (see \Augias\InvoiceBundle\Action\View) as the human-readable layer,
 * and horstoeko/zugferd to build the CII XML and merge it into that PDF.
 *
 * Simplification for this first version: a line with more than one applied
 * tax rate (compound taxes) only has its first tax rate reflected in the CII
 * document — Augias's SIRET/SIREN-gated eligibility targets standard French
 * B2B invoicing, where a line normally carries a single VAT rate.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Provider\SuperPdp\FacturXInvoiceBuilderTest
 */
final readonly class FacturXInvoiceBuilder
{
    /** The mentions every French invoice carries, by UNTDID 4451 subject. */
    public const array LEGAL_NOTES = [
        'PMT' => 'Indemnité forfaitaire pour frais de recouvrement en cas de retard de paiement : 40 €.',
        'PMD' => "Taux de pénalités de retard : trois fois le taux d'intérêt légal.",
        'AAB' => "Pas d'escompte pour paiement anticipé.",
    ];

    /** The tax identifier label that holds a registered e-invoicing address. */
    private const string ELECTRONIC_ADDRESS_LABEL = TaxIdentifierType::ELECTRONIC_ADDRESS;

    /** The exemption reason code for a French company in franchise en base (BT-121). */
    private const string VATEX_FRANCHISE = 'VATEX-FR-FRANCHISE';

    /** UNTDID 2475 "5": the tax falls due on the invoice date. */
    private const string VAT_DUE_ON_INVOICE_DATE = '5';

    /** UNTDID 5189 "95": discount, the reason of a document-level allowance. */
    private const string DISCOUNT_REASON_CODE = '95';

    /**
     * BT-34/BT-49 (seller/buyer electronic address): SUPER PDP's directory only
     * resolves French recipients under Peppol scheme 0225 ("FRCTC electronic
     * address"), keyed on the 9-digit SIREN — confirmed against their API, which
     * rejects any other scheme for a directory entry ("Seulement 0225:, 0208: et
     * 9925: sont supportés"). ISO 6523 0002 (SIRENE, used below for the GlobalId
     * and LegalOrganisation identity fields) is a valid EN16931 identifier but is
     * not a routable Peppol address on their network — using it here silently
     * misroutes every submission.
     */
    private const string PEPPOL_FRANCE_SCHEME = '0225';

    public function __construct(
        private SystemConfig $systemConfig,
        private TaxIdentifierRepository $taxIdentifierRepository,
        private TaxCalculatorInterface $taxCalculator,
        private Environment $twig,
        private BillingTemplateResolver $templateResolver,
        private Generator $pdfGenerator,
        private CompanyBankDetails $bankDetails,
        private DocumentLanguage $language,
    ) {
    }

    /**
     * @throws JsonException
     */
    public function build(Invoice | CreditNote $invoice): string
    {
        $documentBuilder = $this->buildDocument($invoice);

        // The credit note's own PDF: it says AVOIR and names the invoice it
        // corrects, which the invoice templates do not.
        $html = $this->language->in($invoice->getCompany(), fn (): string => $invoice instanceof CreditNote
            ? $this->twig->render('@AugiasInvoice/CreditNote/pdf.html.twig', ['creditNote' => $invoice])
            : $this->twig->render($this->templateResolver->resolve($invoice, BillingTemplateChannel::Pdf), ['invoice' => $invoice]));

        $pdfContent = $this->pdfGenerator->generate($html, protect: false);

        $pdfBuilder = ZugferdDocumentPdfBuilder::fromPdfString($documentBuilder, $pdfContent);
        $pdfBuilder->setAdditionalCreatorTool('Augias');
        $pdfBuilder->generateDocument();

        return $pdfBuilder->downloadString();
    }

    /**
     * @throws JsonException
     */
    public function buildDocument(Invoice | CreditNote $invoice): ZugferdDocumentBuilder
    {
        $client = $invoice->getClient();
        $isCreditNote = $invoice instanceof CreditNote;

        $documentBuilder = ZugferdDocumentBuilder::createNew(ZugferdProfiles::PROFILE_EN16931);

        // A credit note is type 381 with positive amounts: the type carries
        // the meaning, not the sign (EN 16931). A deposit invoice is a
        // prepayment invoice, 386 in the same code list (UNTDID 1001).
        $type = match (true) {
            $isCreditNote => ZugferdInvoiceType::CREDITNOTE,
            $invoice instanceof Invoice && $invoice->isDeposit() => ZugferdInvoiceType::PREPAYMENTINVOICE,
            default => ZugferdInvoiceType::INVOICE,
        };

        $documentBuilder->setDocumentInformation(
            $isCreditNote ? $invoice->getCreditNoteId() : $invoice->getInvoiceId(),
            $type,
            $isCreditNote ? $invoice->getCreditNoteDate() : $invoice->getInvoiceDate(),
            $client?->getCurrencyCode() ?? $this->systemConfig->getCurrency()->getCode(),
        );

        // BG-3: the invoice a credit note corrects, by number and date.
        $credited = $isCreditNote ? $invoice->getCreditedInvoice() : null;

        if ($credited instanceof Invoice && $credited->isNumbered()) {
            $documentBuilder->addDocumentInvoiceReferencedDocument($credited->getInvoiceId(), null, $credited->getInvoiceDate());
        } elseif ($isCreditNote && $invoice->getCreditedPeriodStart() !== null && $invoice->getCreditedPeriodEnd() !== null) {
            // BG-14: a global rebate names the period of the invoices it
            // answers to, in place of a single one.
            $documentBuilder->setDocumentBillingPeriod($invoice->getCreditedPeriodStart(), $invoice->getCreditedPeriodEnd(), null);
        }

        // BT-23: mandatory "cadre de facturation" code, read off the lines. An
        // invoice of goods alone is "B1". Anything with a service stays "S1",
        // mixed included: "M1" would be the exact code, but SUPER PDP rejects
        // "M*" codes outright whenever it classifies the flow as B2BInt
        // (international), where only a goods-or-services code is accepted.
        $documentBuilder->setDocumentBusinessProcess($this->businessProcess($invoice));

        $this->addMandatoryFrenchNotes($documentBuilder);

        // The subject printed above the lines travels as a plain document
        // note (BT-22), without a subject code, like the mention on debits.
        if ($invoice->getSubject() !== null) {
            $documentBuilder->addDocumentNote('Objet : ' . $invoice->getSubject());
        }

        // The mention the law asks of a document issued under the option for
        // VAT on debits, in the data as well as on the page.
        if ($invoice->isVatOnDebits()) {
            $documentBuilder->addDocumentNote(Invoice::VAT_ON_DEBITS_MENTION);
        }

        // BT-72, the actual delivery date. Without one, zugferd still emits an
        // empty ApplicableHeaderTradeDelivery element, which PEPPOL-EN16931-R008
        // rejects — so the invoice date stands in when no delivery date was given.
        $documentBuilder->setDocumentSupplyChainEvent($isCreditNote ? $invoice->getCreditNoteDate() : $invoice->getSupplyDate());

        $this->setSeller($documentBuilder, $invoice->getCompany());

        if ($client instanceof Client) {
            $this->setBuyer($documentBuilder, $client);
        }

        // BG-16: a SEPA credit transfer (BT-81 "58") to the company's account,
        // with the invoice number as the reference to quote (BT-83) — what lets
        // the client's software prepare the transfer on its own.
        // Not on a credit note: there the seller is the one paying back.
        $bank = $isCreditNote ? null : $this->bankDetails->get($invoice->getCompany());

        if (null !== $bank) {
            $documentBuilder->addDocumentPaymentMeanToCreditTransfer($bank->iban, payeeBic: $bank->bic, paymentReference: $invoice->getInvoiceId());
        }

        $result = $this->taxCalculator->calculate($invoice);

        /** @var list<Line> $lines */
        $lines = array_values($invoice->getLines()->toArray());

        /** @var array<string, array{category: TaxCategory, rate: ?float, net: float, basis: float, tax: float}> $vatGroups */
        $vatGroups = [];
        $lineTotal = 0.0;
        $documentTax = $this->documentVat($result);
        // Lines of text only are no lines to EN 16931, which wants a quantity
        // and a price on each: their text goes, as a note, on the line that
        // follows them (BT-127).
        $notes = [];

        foreach ($lines as $index => $line) {
            $breakdown = $result->lineBreakdowns[$index] ?? null;

            if ($line->isNote()) {
                $notes[] = (string) $line->getDescription();

                continue;
            }

            // Disbursements are not on the invoice: they go out on a note of
            // their own. EN 16931 forbids a "not subject to VAT" breakdown next
            // to any other (BR-O-11), and a disbursement note is not an invoice,
            // so it never reaches the platform at all.
            if ($breakdown === null || $line->isDisbursement()) {
                continue;
            }

            $qty = $line->getQty()->toFloat();
            // LineBreakdown/TaxSummaryRow amounts are minor units (cents), like
            // Invoice::getTotal()/getBaseTotal() — must go through minorToFloat()
            // the same way, or every amount ends up 100x too large in the XML.
            $lineNet = $this->minorToFloat($breakdown->lineSubtotal);
            $unitPrice = $qty !== 0.0 ? $lineNet / $qty : $lineNet;
            $lineTotal += $lineNet;

            $documentBuilder->addNewPosition((string) $line->getId());
            if ($notes !== []) {
                $documentBuilder->setDocumentPositionNote(implode("\n", $notes));
                $notes = [];
            }
            $documentBuilder->setDocumentPositionProductDetails((string) $line->getDescription());
            $documentBuilder->setDocumentPositionNetPrice($unitPrice);
            // What the quantity counts, as the catalogue or the user set it on the line (BT-130).
            $documentBuilder->setDocumentPositionQuantity($qty, $line->getUnit()->unCode());

            /** @var TaxSummaryRow|null $taxRow */
            $taxRow = $breakdown->taxRows[0] ?? null;
            $category = $this->lineVatCategory($line);

            // EN 16931 has no VAT on the invoice as a whole: every line states
            // its own. A rate set on the document goes on each line that has
            // none of its own, with the line's share of the tax — without it,
            // the lines said 0 % while the total carried the tax, and the
            // platform refused the invoice (BR-CO-14).
            if ($documentTax instanceof TaxSummaryRow && ! $line->getTaxes()->first() instanceof LineTax && ! $this->systemConfig->isVatExempt()) {
                $category = $documentTax->category;
                $taxRow = $this->share($documentTax, $breakdown->taxableAmount, $result->taxableTotal);
            }

            $categoryCode = $this->mapVatCategory($category);
            $rate = $this->categoryRate($category, $taxRow);
            $taxAmount = $taxRow !== null ? $this->minorToFloat($taxRow->amount) : 0.0;

            // No exemption reason on a line. EN 16931 gives the reason once, in
            // the VAT breakdown of the document (BT-120 and BT-121); a line
            // states its category and its rate and nothing more. The Factur-X
            // EN 16931 profile marks both elements "not used" here, and SUPER
            // PDP's validator refuses the document for it (seen 16/11/2026 on
            // every invoice of a company in franchise).
            $documentBuilder->addDocumentPositionTax($categoryCode, ZugferdVatTypeCodes::VALUE_ADDED_TAX, $rate);
            $documentBuilder->setDocumentPositionLineSummation($lineNet);

            $groupKey = $categoryCode . '|' . ($rate ?? 'null');
            $vatGroups[$groupKey] ??= [
                'category' => $category,
                'rate' => $rate,
                'net' => 0.0,
                'basis' => 0.0,
                'tax' => 0.0,
            ];
            $vatGroups[$groupKey]['net'] += $lineNet;
            $vatGroups[$groupKey]['basis'] += $this->minorToFloat($breakdown->taxableAmount);
            $vatGroups[$groupKey]['tax'] += $taxAmount;
        }

        // A note after the last line has no line to sit on: the invoice's own.
        if ($notes !== []) {
            $documentBuilder->addDocumentNote(implode("\n", $notes));
        }

        $allowanceTotal = 0.0;

        foreach ($vatGroups as $group) {
            [$exemptionReason, $exemptionReasonCode] = $this->exemptionReasonFor($group['category']);

            // A discount on the invoice is a document-level allowance (BG-20),
            // one per VAT category and rate, since each lowers the base of its
            // own breakdown: the lines keep their price, the breakdown is
            // charged on what is left.
            $allowance = round($group['net'] - $group['basis'], 2);

            if ($allowance > 0.0) {
                $documentBuilder->addDocumentAllowanceCharge(
                    $allowance,
                    false,
                    $this->mapVatCategory($group['category']),
                    ZugferdVatTypeCodes::VALUE_ADDED_TAX,
                    $group['rate'],
                    reasonCode: self::DISCOUNT_REASON_CODE,
                    reason: 'Remise',
                );
                $allowanceTotal += $allowance;
            }

            $documentBuilder->addDocumentTax(
                $this->mapVatCategory($group['category']),
                ZugferdVatTypeCodes::VALUE_ADDED_TAX,
                round($group['basis'], 2),
                // Shares of a document-level tax are not whole cents; their
                // sum is.
                round($group['tax'], 2),
                $group['rate'],
                $exemptionReason,
                $exemptionReasonCode,
                // BT-8: under the option for VAT on debits the tax falls due on
                // the invoice date — "5" in UNTDID 2475, the list CII uses.
                // Left out otherwise, which is the cash rule.
                dueDateTypeCode: $invoice->isVatOnDebits() ? self::VAT_DUE_ON_INVOICE_DATE : null,
            );
        }

        // BR-CO-10: the header's line-total must equal the sum of the individual
        // position totals set via setDocumentPositionLineSummation() above — using
        // Invoice::getBaseTotal() here instead risks diverging by rounding cents
        // from a total computed independently elsewhere in the app.
        // The fees alone — the figures the invoice document shows, the
        // disbursements being on the note.
        $documentBuilder->setDocumentSummation(
            $this->minorToFloat($this->feesTotal($invoice)),
            $this->minorToFloat($this->feesPayableAmount($invoice)),
            $lineTotal,
            null,
            $allowanceTotal > 0.0 ? round($allowanceTotal, 2) : null,
            round($lineTotal - $allowanceTotal, 2),
            $this->minorToFloat($invoice->getTax()),
        );

        return $documentBuilder;
    }

    private function setSeller(ZugferdDocumentBuilder $documentBuilder, Company $company): void
    {
        $name = $this->systemConfig->get('system/company/company_name') ?? $company->getName();

        $documentBuilder->setDocumentSeller($name);
        $this->setAddress($documentBuilder->setDocumentSellerAddress(...), $this->companyAddress());

        $vatNumber = null;
        $companyNumber = null;
        $sellerSiren = null;

        foreach ($this->taxIdentifierRepository->findCompanyIdentifiers($company->getId()) as $identifier) {
            if ($this->isFrenchCompanyNumber($identifier)) {
                $siret = $identifier->getValue();
                // The SIRET when there is one: it is the tax registration a
                // company in franchise is named by (see below).
                $companyNumber = null === $companyNumber || strlen((string) $siret) === 14 ? $siret : $companyNumber;
                $globalSiren = $this->sirenForScheme0002($siret);

                // A SIRET and a SIREN both name the same company: one global
                // ID, or EN 16931 refuses the second (FX-SCH-A-000164,
                // BR-FR-CO-10). The company register fills in both.
                if ($globalSiren !== null && $globalSiren !== $sellerSiren) {
                    $documentBuilder->addDocumentSellerGlobalId($globalSiren, ZugferdSchemeIdentifiers::ISO_6523_0002);
                    $documentBuilder->setDocumentSellerLegalOrganisation($globalSiren, ZugferdSchemeIdentifiers::ISO_6523_0002, null);
                    $sellerSiren = $globalSiren;
                }

                $documentBuilder->setDocumentSellerCommunication(self::PEPPOL_FRANCE_SCHEME, $this->siren($siret));

                continue;
            }

            if ($identifier->getLabel() === 'TVA intracommunautaire') {
                $vatNumber = $identifier->getValue();
                $documentBuilder->addDocumentSellerVATRegistrationNumber($vatNumber);
            }
        }

        $this->useElectronicAddress($documentBuilder->setDocumentSellerCommunication(...), $this->taxIdentifierRepository->findCompanyIdentifiers($company->getId()));

        // BR-E-02: an exempt invoice has to name the seller for tax purposes,
        // by VAT number (BT-31) or tax registration (BT-32). A company in
        // franchise en base usually has no VAT number at all; its SIRET, under
        // scheme "FC", is the tax registration it does have — the fix the
        // French Factur-X implementations settled on for micro-entrepreneurs.
        if (null === $vatNumber && null !== $companyNumber && $this->systemConfig->isVatExempt()) {
            $documentBuilder->addDocumentSellerTaxNumber($companyNumber);
        }
    }

    private function setBuyer(ZugferdDocumentBuilder $documentBuilder, Client $client): void
    {
        $documentBuilder->setDocumentBuyer((string) $client->getName());

        $address = null;

        foreach ($client->getAddresses() as $candidate) {
            if (! $candidate->isEmpty()) {
                $address = $candidate;

                break;
            }
        }

        $this->setAddress($documentBuilder->setDocumentBuyerAddress(...), $address);

        $buyerSiren = null;

        foreach ($client->getTaxIdentifiers() as $identifier) {
            if ($this->isFrenchCompanyNumber($identifier)) {
                $siret = $identifier->getValue();
                $globalSiren = $this->sirenForScheme0002($siret);

                // Once, however many of SIRET and SIREN name it (see setSeller()).
                if ($globalSiren !== null && $globalSiren !== $buyerSiren) {
                    $documentBuilder->addDocumentBuyerGlobalId($globalSiren, ZugferdSchemeIdentifiers::ISO_6523_0002);
                    $documentBuilder->setDocumentBuyerLegalOrganisation($globalSiren, ZugferdSchemeIdentifiers::ISO_6523_0002, null);
                    $buyerSiren = $globalSiren;
                }

                $documentBuilder->setDocumentBuyerCommunication(self::PEPPOL_FRANCE_SCHEME, $this->siren($siret));

                continue;
            }

            if ($identifier->getLabel() === 'TVA intracommunautaire') {
                $documentBuilder->addDocumentBuyerVATRegistrationNumber($identifier->getValue());
            }
        }

        $this->useElectronicAddress($documentBuilder->setDocumentBuyerCommunication(...), $client->getTaxIdentifiers());
    }

    /**
     * BT-34 / BT-49: where the invoice — and every answer to it — is
     * delivered. The SIREN by default, set above; an explicit "Adresse
     * électronique" wins when there is one: a registered address can carry
     * a suffix, and an answer sent to the bare SIREN then has nowhere to go
     * ("L'adresse électronique (MDT-73) est invalide", as SUPER PDP put it).
     *
     * Entered with or without its "0225:" scheme prefix.
     *
     * @param callable(string, string): mixed $setCommunication
     * @param iterable<TaxIdentifier>          $identifiers
     */
    private function useElectronicAddress(callable $setCommunication, iterable $identifiers): void
    {
        foreach ($identifiers as $identifier) {
            $value = trim((string) $identifier->getValue());

            if ($identifier->getLabel() !== self::ELECTRONIC_ADDRESS_LABEL || '' === $value) {
                continue;
            }

            $setCommunication(self::PEPPOL_FRANCE_SCHEME, str_starts_with($value, self::PEPPOL_FRANCE_SCHEME . ':')
                ? substr($value, strlen(self::PEPPOL_FRANCE_SCHEME) + 1)
                : $value);

            return;
        }
    }

    /**
     * BR-08/BR-09 (and their buyer equivalents BR-10/BR-11): an invoice must always
     * carry a seller/buyer postal address with at least a country code, even when
     * nothing else is configured — so, unlike the other optional fields, country
     * falls back to "FR" rather than being left out.
     *
     * @param callable(?string, ?string, ?string, ?string, ?string, ?string): mixed $setter
     */
    private function setAddress(callable $setter, ?Address $address): void
    {
        if ($address instanceof Address && $address->isEmpty()) {
            $address = null;
        }

        $setter(
            $address?->getStreet1(),
            $address?->getStreet2(),
            null,
            $address?->getZip(),
            $address?->getCity(),
            $address?->getCountry() ?? 'FR',
        );
    }

    /**
     * @throws JsonException
     */
    private function companyAddress(): ?Address
    {
        $raw = $this->systemConfig->get('system/company/contact_details/address');

        if ($raw === null || $raw === '') {
            return null;
        }

        /** @var array{street1: ?string, street2: ?string, city: ?string, state: ?string, zip: ?string, country: ?string} $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return Address::fromArray($decoded);
    }

    /**
     * A French SIREN/SIRET feeds three different EN16931 fields: the party
     * identifier (BT-29/46, GlobalID) and the legal registration identifier
     * (BT-30/47, SpecifiedLegalOrganization) under ISO 6523 ICD "0002" (the
     * French SIRENE registry) unchanged, and the electronic/routing address
     * (BT-34/49) under scheme "0225" via {@see siren()} — SUPER PDP reports
     * each of these as missing independently if only some are set.
     */
    private function isFrenchCompanyNumber(TaxIdentifier $identifier): bool
    {
        return $identifier->getLabel() === 'SIRET' || $identifier->getLabel() === 'SIREN';
    }

    /**
     * A Peppol scheme-0225 address is keyed on the 9-digit SIREN, not the
     * 14-digit SIRET (SIREN + 5-digit NIC establishment code) — Augias's
     * "SIRET"/"SIREN" tax identifier labels don't distinguish the two, so the
     * SIREN is extracted only when the value is unambiguously a full SIRET
     * (14 numeric digits). Anything else — already a bare SIREN, a malformed
     * value, or a provider-specific non-numeric test address — is passed
     * through unchanged rather than blindly cut to 9 characters, since a
     * SIRET is the only shape this can reliably recognise.
     */
    private function siren(?string $identifierValue): ?string
    {
        if ($identifierValue === null) {
            return null;
        }

        return strlen($identifierValue) === 14 && ctype_digit($identifierValue)
            ? substr($identifierValue, 0, 9)
            : $identifierValue;
    }

    /**
     * BR-FR-32: any Party identifier under ISO 6523 scheme "0002" (the GlobalID
     * and SpecifiedLegalOrganization fields this feeds) must be composed of
     * exactly 9 digits — a full 14-digit SIRET fails this rule outright, so
     * unlike siren() (used for the routing address, which has no such
     * digit-count constraint) this always needs a 9-digit result or nothing:
     * a real SIRET's leading 9 digits, a bare 9-digit SIREN passed through, or
     * — for a compound identifier not shaped like either — its leading 9
     * characters only if they happen to be all-numeric. Anything else can't be
     * made compliant, so the field is left unset rather than submit a value
     * that fails schema validation.
     */
    private function sirenForScheme0002(?string $identifierValue): ?string
    {
        if ($identifierValue === null || strlen($identifierValue) < 9) {
            return null;
        }

        $candidate = substr($identifierValue, 0, 9);

        return ctype_digit($candidate) ? $candidate : null;
    }

    /**
     * BR-FR-05/BT-22: three legal mentions French law requires on every invoice
     * (recovery-fee indemnity, late-payment penalty rate, early-payment discount
     * policy — Code de commerce art. L441-10/D441-5). Augias doesn't let a
     * company customize this wording yet, so fixed boilerplate text is used.
     */
    private function addMandatoryFrenchNotes(ZugferdDocumentBuilder $documentBuilder): void
    {
        foreach (self::LEGAL_NOTES as $subject => $note) {
            $documentBuilder->addDocumentNote($note, null, $subject);
        }
    }

    /**
     * "B1" when every line sold is goods, "S1" otherwise. Disbursements sell
     * nothing and do not count either way.
     */
    /**
     * The document's total without its disbursements, which travel on a note
     * of their own. The invoice works it out itself; a credit note the same way.
     *
     * @throws MathException
     */
    private function feesTotal(Invoice | CreditNote $document): BigNumber
    {
        if ($document instanceof Invoice) {
            return $document->getFeesTotal();
        }

        return $document->getTotal()->toBigDecimal()->minus($document->getDisbursementTotal());
    }

    /**
     * @throws MathException
     */
    private function feesPayableAmount(Invoice | CreditNote $document): BigNumber
    {
        if ($document instanceof Invoice) {
            return $document->getFeesPayableAmount();
        }

        $payable = $document->getPayableAmount();

        if ($payable->isZero()) {
            $payable = $document->getTotal()->toBigDecimal()->minus($document->getWithholdingAmount());
        }

        return $payable->toBigDecimal()->minus($document->getDisbursementTotal());
    }

    private function businessProcess(Invoice | CreditNote $invoice): string
    {
        $goods = false;

        foreach ($invoice->getLines() as $line) {
            if ($line->isDisbursement() || $line->isNote()) {
                continue;
            }

            if ($line->getSupplyType() !== SupplyType::Goods) {
                return 'S1';
            }

            $goods = true;
        }

        return $goods ? 'B1' : 'S1';
    }

    /**
     * The line's own tax category, read directly from its LineTax entities rather
     * than the calculator's summary rows — the calculator silently skips Exempt
     * rows entirely (see LineTaxCalculator), which would otherwise make a
     * deliberately Exempt line indistinguishable from one with no tax at all.
     * A line with no tax at all defaults to ZeroRated: unlike OutOfScope/Exempt,
     * it doesn't require an exemption reason and doesn't forbid a seller/buyer VAT
     * number elsewhere on the invoice (BR-O-02), so it's the safer unknown-case default.
     */
    /**
     * Read from the line's own snapshot rather than the calculator, deliberately,
     * because LineTaxCalculator drops Exempt rows entirely.
     *
     * A line with no tax at all used to fall back to ZeroRated — code "Z", which
     * claims a 0% rate was applied. For a company in franchise en base that is
     * simply wrong: no rate applies, which is code "E". The fallback now follows
     * the company's VAT status.
     */
    private function lineVatCategory(Line $line): TaxCategory
    {
        // A company in franchise charges no VAT on any line, whatever rate a
        // line still carries — copied from a quote, or set before the company
        // was marked exempt. The calculator already ignores that rate; the
        // category has to say the same, or the line goes out as standard-rated.
        if ($this->systemConfig->isVatExempt()) {
            return TaxCategory::Exempt;
        }

        $firstTax = $line->getTaxes()->first();

        if ($firstTax instanceof LineTax) {
            return $firstTax->getCategorySnapshot();
        }

        return TaxCategory::ZeroRated;
    }

    /**
     * The VAT set on the invoice as a whole, if any: the first rate added to
     * it. A flat amount is not a rate a line can carry, withholding is not
     * VAT, and a note is not an amount.
     */
    private function documentVat(CalculationResult $result): ?TaxSummaryRow
    {
        foreach ($result->invoiceLevelBreakdown->taxRows as $row) {
            if (TaxDirection::Additive === $row->direction && TaxType::FlatRate !== $row->type) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The line's part of a tax on the whole invoice, in proportion to its net.
     */
    private function share(TaxSummaryRow $row, BigDecimal $lineSubtotal, BigDecimal $subTotal): TaxSummaryRow
    {
        return new TaxSummaryRow(
            $row->name,
            $row->rate,
            $row->category,
            $row->type,
            $row->compound,
            $subTotal->isPositive() ? $row->amount->multipliedBy($lineSubtotal)->dividedBy($subTotal, 10, RoundingMode::HalfEven) : BigDecimal::zero(),
            $row->sequence,
            $row->direction,
            $row->note,
        );
    }

    private function categoryRate(TaxCategory $category, ?TaxSummaryRow $taxRow): ?float
    {
        // BR-O-05: "Not subject to VAT" carries no rate at all. "Exempt" is not
        // the same: BR-E-05 wants its rate, and it is zero.
        if ($category === TaxCategory::OutOfScope) {
            return null;
        }

        if ($category === TaxCategory::Exempt) {
            return 0.0;
        }

        return $taxRow !== null ? (float) $taxRow->rate : 0.0;
    }

    /**
     * The configured exemption wording, falling back to a generic phrase for a
     * company that is liable overall but has an exempt line.
     */
    private function exemptionText(): string
    {
        return $this->systemConfig->isVatExempt()
            ? $this->systemConfig->vatExemptMention()
            : 'Exonération de TVA';
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function exemptionReasonFor(TaxCategory $category): array
    {
        return match ($category) {
            // BR-O-10: category "O" needs an exemption reason code or text.
            TaxCategory::OutOfScope => ['Non soumis à la TVA', ZugferdVATExemptionReasonCode::VATEX_EU_O],
            // The equivalent rule for "E". In franchise en base the French code
            // is VATEX-FR-FRANCHISE, next to the company's own wording — the
            // article 293 B mention it is required to carry, so the receiving
            // platform sees the same reason the printed invoice does. Any other
            // exemption keeps the text alone: no single code fits every basis.
            TaxCategory::Exempt => [
                $this->exemptionText(),
                $this->systemConfig->isVatExempt() ? self::VATEX_FRANCHISE : null,
            ],
            default => [null, null],
        };
    }

    private function mapVatCategory(TaxCategory $category): string
    {
        return match ($category) {
            TaxCategory::Standard => ZugferdVatCategoryCodes::STAN_RATE,
            TaxCategory::ZeroRated => ZugferdVatCategoryCodes::ZERO_RATE_GOOD,
            TaxCategory::Exempt => ZugferdVatCategoryCodes::EXEM_FROM_TAX,
            TaxCategory::OutOfScope => ZugferdVatCategoryCodes::SERV_OUTS_SCOP_OF_TAX,
            TaxCategory::ReverseCharge => ZugferdVatCategoryCodes::VAT_REVE_CHAR,
        };
    }

    private function minorToFloat(BigNumber $minorUnits): float
    {
        return $minorUnits->toFloat() / 100;
    }
}
