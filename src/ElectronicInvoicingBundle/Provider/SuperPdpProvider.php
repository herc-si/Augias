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

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Enum\AccountVerification;
use Augias\ElectronicInvoicingBundle\Enum\ElectronicInvoiceProcessingStatus;
use Augias\ElectronicInvoicingBundle\Enum\ReceiptResponse;
use Augias\ElectronicInvoicingBundle\Enum\ResponseReason;
use Augias\ElectronicInvoicingBundle\Form\Type\Provider\SuperPdpConfigType;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\ElectronicAddressResolver;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\EreportingPreviewParser;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\FacturXInvoiceBuilder;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpAccessTokens;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpApiException;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpClient;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Throwable;
use function array_filter;
use function array_key_last;
use function array_keys;
use function array_map;
use function array_values;
use function in_array;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function str_contains;
use function usort;

/**
 * Sends the invoice as a Factur-X document to SUPER PDP
 * (https://www.superpdp.tech), a French Plateforme Agréée (PA/PDP) for the
 * electronic-invoicing reform, and, more generally, the Peppol network.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Provider\SuperPdpProviderTest
 */
#[AsTaggedItem('super_pdp')]
final readonly class SuperPdpProvider implements ElectronicInvoiceProviderInterface, ElectronicInvoiceReceiverInterface, ElectronicInvoiceAccountCheckerInterface, ElectronicInvoiceResponderInterface, ElectronicReporterInterface, ElectronicDeclarationsInterface, ElectronicInvoiceVatSettingsInterface, ElectronicBuyerDirectoryInterface
{
    /**
     * BT-8 values meaning the supplier's VAT falls due on the invoice date —
     * its option for debits. SUPER PDP reports "3" (UNTDID 2005, the semantic
     * model's list) for what a CII invoice carries as "5" (UNTDID 2475).
     *
     * @var list<string>
     */
    private const array VAT_ON_INVOICE_DATE_CODES = ['3', '5'];

    /**
     * `fr:*` codes per https://api.superpdp.tech/openapi/superpdp.json that mean
     * the invoice reached its recipient without being refused (fr:205 Accepted,
     * fr:206 Partly accepted, fr:209 Completed), or was paid (fr:211 Payment
     * sent, fr:212 Payment received — which Augias sends itself, and can come
     * back as the latest status before any acceptance does) — the single
     * source of truth for this, also consumed by {@see \Augias\ElectronicInvoicingBundle\Command\PollSuperPdpInvoiceStatusCommand}.
     */
    public const array ACCEPTED_STATUS_CODES = ['fr:205', 'fr:206', 'fr:209', 'fr:211', 'fr:212'];

    /**
     * fr:210 Refused, fr:213 Rejected, fr:501 Inadmissible, plus the `api:*`
     * codes that mean SUPER PDP itself will not process the invoice any further.
     */
    public const array REJECTED_STATUS_CODES = [self::REFUSED_STATUS_CODE, 'fr:213', 'fr:501', 'api:rejected', 'api:invalid'];

    /**
     * fr:210 Refused — the client will not pay it, and said why: final. The
     * invoice is no longer chased (see the reminder queries).
     */
    public const string REFUSED_STATUS_CODE = 'fr:210';

    /**
     * fr:207 Disputed — the client disagrees with part of the invoice. Not
     * terminal: an acceptance or a refusal follows once it is settled.
     */
    public const string DISPUTED_STATUS_CODE = 'fr:207';

    /**
     * fr:208 Suspended — the client's platform waits for something missing
     * (an order reference, an attachment); the invoice is completed (fr:209)
     * or refused once it comes.
     */
    public const string SUSPENDED_STATUS_CODE = 'fr:208';

    /**
     * Said of an invoice sent to a buyer the directory does not list
     * (« L'adresse électronique (MDT-73) est invalide » when its payment was
     * reported, 27/11/2026).
     */
    public const string BUYER_NOT_IN_DIRECTORY = 'einvoicing.provider.super_pdp.buyer_not_in_directory';

    /** fr:212 Payment received: the last thing that happens to an invoice. */
    public const string PAID_STATUS_CODE = 'fr:212';

    public function __construct(
        private FacturXInvoiceBuilder $documentBuilder,
        private SuperPdpClient $client,
        private LoggerInterface $logger,
        private SystemConfig $systemConfig,
        private ElectronicAddressResolver $addressResolver,
        private SuperPdpAccessTokens $tokens,
        private EreportingPreviewParser $previewParser,
    ) {
    }

    /**
     * Whose account this is, whether SUPER PDP has verified that identity, and
     * whether the VAT settings it holds for the company agree with Augias's.
     *
     * Those settings are not decoration: SUPER PDP files the company's
     * e-reporting to the tax administration on the schedule its VAT regime
     * sets, and reports payments for services only when VAT is not on debits.
     *
     * @param array<string, mixed> $config
     */
    public function checkAccount(array $config): ElectronicInvoiceAccountStatus
    {
        if (! $this->tokens->hasCredentials($config)) {
            return ElectronicInvoiceAccountStatus::refused('einvoicing.provider.super_pdp.missing_credentials');
        }

        try {
            $accessToken = $this->tokens->accessToken($config);
            $verification = AccountVerification::tryFrom((string) ($this->client->getSession($accessToken)['company_verification_status'] ?? ''))
                ?? AccountVerification::Unknown;

            // Nothing else answers until the identity is verified.
            if (! $verification->isUsable()) {
                return new ElectronicInvoiceAccountStatus($verification);
            }

            $company = $this->client->getCompany($accessToken);
        } catch (SuperPdpApiException $e) {
            $this->logger->warning('Could not check the SUPER PDP account.', ['exception' => $e]);

            return match (true) {
                // The company withdrew its consent, or nothing used the
                // connection for a year.
                $e->isInvalidGrant() => ElectronicInvoiceAccountStatus::refused('einvoicing.provider.super_pdp.disconnected'),
                $e->isUnauthorized() => ElectronicInvoiceAccountStatus::refused('einvoicing.provider.super_pdp.bad_credentials'),
                default => ElectronicInvoiceAccountStatus::unreachable($e->getMessage()),
            };
        }

        $warnings = $this->vatSettingWarnings($company);

        return new ElectronicInvoiceAccountStatus(
            $verification,
            is_string($company['formal_name'] ?? null) ? $company['formal_name'] : null,
            is_string($company['number'] ?? null) ? $company['number'] : null,
            is_string($company['env'] ?? null) ? $company['env'] : null,
            warnings: $warnings,
            vatAlignable: [] !== $warnings && '' !== $this->vatRegimeToSet($company),
        );
    }

    /**
     * Tells SUPER PDP the VAT regime Augias reads off its settings — or keeps
     * the one SUPER PDP holds when Augias cannot name it — and the option for
     * VAT on debits.
     *
     * @param array<string, mixed> $config
     */
    public function alignVatSettings(array $config): void
    {
        try {
            $accessToken = $this->tokens->accessToken($config);
            $regime = $this->vatRegimeToSet($this->client->getCompany($accessToken));

            if ('' === $regime) {
                throw new ElectronicInvoiceVatSettingsException('einvoicing.account.align.unknown_regime');
            }

            $this->client->updateVatSettings($accessToken, $regime, $this->systemConfig->isVatOnDebits());
        } catch (SuperPdpApiException $e) {
            $this->logger->warning('Could not set the VAT settings at SUPER PDP.', ['exception' => $e]);

            throw new ElectronicInvoiceVatSettingsException($e->getMessage(), previous: $e);
        }
    }

    /**
     * The regime to give SUPER PDP: Augias's when it can tell it, otherwise
     * the one already there. Empty when neither knows.
     *
     * @param array<string, mixed> $company
     */
    private function vatRegimeToSet(array $company): string
    {
        return $this->expectedVatRegime() ?? (is_string($company['vat_regime'] ?? null) ? $company['vat_regime'] : '');
    }

    /**
     * Where the VAT settings SUPER PDP holds for the company disagree with
     * Augias's.
     *
     * @param array<string, mixed> $company
     *
     * @return list<string>
     */
    private function vatSettingWarnings(array $company): array
    {
        $warnings = [];

        if (($company['has_vat_on_debits'] ?? false) !== $this->systemConfig->isVatOnDebits()) {
            $warnings[] = 'einvoicing.account.warning.vat_on_debits';
        }

        $regime = is_string($company['vat_regime'] ?? null) ? $company['vat_regime'] : '';
        $expected = $this->expectedVatRegime();

        if ('' === $regime) {
            $warnings[] = 'einvoicing.account.warning.vat_regime_missing';
        } elseif (null !== $expected && $expected !== $regime) {
            $warnings[] = 'einvoicing.account.warning.vat_regime_mismatch';
        }

        return $warnings;
    }

    /**
     * SUPER PDP's name for the company's VAT regime, as far as Augias can
     * tell it: exempt, or the rhythm VAT is declared on. Null when that
     * rhythm is not one SUPER PDP names.
     */
    private function expectedVatRegime(): ?string
    {
        if ($this->systemConfig->isVatExempt()) {
            return 'vat_exemption';
        }

        $rhythm = trim((string) $this->systemConfig->get(SystemConfig::VAT_PERIODICITY_CONFIG_PATH));
        $rhythm = '' === $rhythm ? trim((string) $this->systemConfig->get(SystemConfig::DECLARATION_PERIODICITY_CONFIG_PATH)) : $rhythm;

        return match ($rhythm) {
            'month' => 'monthly',
            'quarter' => 'quarterly',
            default => null,
        };
    }

    /**
     * What to tell the user when SUPER PDP refuses: until the company is
     * verified, it answers 403 to everything, and its own message says
     * nothing about why.
     */
    /**
     * @param array<string, mixed> $config
     */
    private function forbiddenReason(array $config, SuperPdpApiException $e): string
    {
        // A bare SIREN the directory does not know.
        if ($e->isReceiverUnreachable()) {
            return 'einvoicing.provider.super_pdp.receiver_unreachable';
        }

        if (! $e->isForbidden()) {
            return $e->getMessage();
        }

        try {
            $status = AccountVerification::tryFrom((string) ($this->client->getSession($this->tokens->accessToken($config))['company_verification_status'] ?? ''));
        } catch (SuperPdpApiException) {
            return $e->getMessage();
        }

        return match ($status) {
            AccountVerification::NeedsReview => 'einvoicing.provider.super_pdp.needs_review',
            AccountVerification::Failed => 'einvoicing.provider.super_pdp.verification_failed',
            default => $e->getMessage(),
        };
    }

    public static function getName(): string
    {
        return 'super_pdp';
    }

    public function getForm(): string
    {
        return SuperPdpConfigType::class;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function send(Invoice | CreditNote $invoice, array $config): ElectronicInvoiceSubmissionResult
    {
        if (! $this->tokens->hasCredentials($config)) {
            return ElectronicInvoiceSubmissionResult::failure('einvoicing.provider.super_pdp.missing_credentials');
        }

        try {
            $accessToken = $this->tokens->accessToken($config);
            // Where the invoice goes, and where answers come back to — found
            // in the directory when nobody typed it. Before building, since
            // the e-invoice carries both addresses.
            $reachable = $this->addressResolver->resolve($accessToken, $invoice->getCompany(), $invoice->getClient());
            $document = $this->documentBuilder->build($invoice);
            $response = $this->client->sendInvoice($accessToken, $document, (string) $invoice->getId());
        } catch (SuperPdpApiException $e) {
            // A client nobody can reach on the network is the client's
            // situation: the invoice's history and the alert tell the user. As
            // an error it filled the operators' error journal with what was
            // never a fault (10/12/2026).
            $e->isReceiverUnreachable()
                ? $this->logger->warning('SUPER PDP found no one to take the invoice at the client\'s address.', ['exception' => $e, 'invoice' => (string) $invoice->getId()])
                : $this->logger->error('SUPER PDP rejected the invoice submission.', ['exception' => $e, 'invoice' => (string) $invoice->getId()]);

            return ElectronicInvoiceSubmissionResult::failure($this->forbiddenReason($config, $e));
        } catch (Throwable $e) {
            $this->logger->error('Failed to build or send the Factur-X document for SUPER PDP.', ['exception' => $e, 'invoice' => (string) $invoice->getId()]);

            return ElectronicInvoiceSubmissionResult::failure('einvoicing.provider.super_pdp.build_failed');
        }

        $externalReference = $response['id'] ?? null;

        return ElectronicInvoiceSubmissionResult::success(
            is_int($externalReference) || is_string($externalReference) ? (string) $externalReference : null,
            // Sent all the same: issuing it electronically is the seller's
            // duty, and the platform makes it available. Only what follows
            // — answers, « encaissée » — has nowhere to go.
            false === $reachable ? self::BUYER_NOT_IN_DIRECTORY : null,
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    public function buyerReachable(array $config, Client $buyer): ?bool
    {
        if (! $this->tokens->hasCredentials($config)) {
            return null;
        }

        try {
            return $this->addressResolver->buyerReachable($this->tokens->accessToken($config), $buyer);
        } catch (SuperPdpApiException) {
            return null;
        }
    }

    public function resolveProcessingStatus(ElectronicInvoiceSubmission $submission): ElectronicInvoiceProcessingStatus
    {
        if (! $submission->isSuccess()) {
            return ElectronicInvoiceProcessingStatus::Rejected;
        }

        $statusCode = $submission->getStatusCode();

        return match (true) {
            $statusCode === null => ElectronicInvoiceProcessingStatus::Pending,
            self::REFUSED_STATUS_CODE === $statusCode => ElectronicInvoiceProcessingStatus::Refused,
            in_array($statusCode, self::REJECTED_STATUS_CODES, true) => ElectronicInvoiceProcessingStatus::Rejected,
            in_array($statusCode, self::ACCEPTED_STATUS_CODES, true) => ElectronicInvoiceProcessingStatus::Accepted,
            self::DISPUTED_STATUS_CODE === $statusCode => ElectronicInvoiceProcessingStatus::Disputed,
            self::SUSPENDED_STATUS_CODE === $statusCode => ElectronicInvoiceProcessingStatus::Suspended,
            default => ElectronicInvoiceProcessingStatus::Pending,
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    public function fetchIncoming(array $config, ?string $afterExternalReference): array
    {
        if (! $this->tokens->hasCredentials($config)) {
            return [];
        }

        try {
            $accessToken = $this->tokens->accessToken($config);
            $response = $this->client->listIncomingInvoices(
                $accessToken,
                $afterExternalReference !== null ? (int) $afterExternalReference : null,
            );
        } catch (SuperPdpApiException $e) {
            // Said plainly: an unverified account is refused on every route,
            // and a bare 403 in the log would not tell anyone why nothing
            // arrives.
            $this->logger->error('Failed to list incoming invoices from SUPER PDP.', [
                'exception' => $e,
                'reason' => $this->forbiddenReason($config, $e),
            ]);

            return [];
        }

        $items = $response['data'] ?? null;

        if (! is_array($items)) {
            return [];
        }

        $results = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $results[] = $this->mapIncomingInvoice($item);
            }
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws SuperPdpApiException
     */
    public function downloadIncomingDocument(array $config, string $externalReference): DownloadedElectronicInvoiceDocument
    {
        if (! $this->tokens->hasCredentials($config)) {
            throw new SuperPdpApiException('Missing SUPER PDP credentials.');
        }

        $accessToken = $this->tokens->accessToken($config);
        $raw = $this->client->downloadInvoiceDocument($accessToken, $externalReference);

        $mimeType = $raw['content_type'];

        return new DownloadedElectronicInvoiceDocument(
            $raw['content'],
            $mimeType,
            str_contains($mimeType, 'pdf') ? 'pdf' : 'xml',
        );
    }

    /**
     * The `events` array of a raw `invoice_overview` API response — shared by
     * fetchIncoming() and {@see \Augias\ElectronicInvoicingBundle\Command\PollSuperPdpInvoiceStatusCommand},
     * both of which only care about the most recently reported status code.
     *
     * Ordered by `id` (SUPER PDP's own auto-incrementing, always-monotonic
     * event id per the OpenAPI spec) rather than `created_at`: two events can
     * be created microseconds apart with a *different number of fractional
     * digits* in their timestamp strings (observed: "...40.43454Z" vs
     * "...40.434541Z") — comparing those as plain strings sorts the shorter
     * one after the longer one regardless of which is actually earlier,
     * silently picking a stale status.
     */
    public static function latestStatusCode(mixed $events): ?string
    {
        // Paid is the last thing that happens to an invoice, whatever comes
        // in after: the buyer's "payment sent" (fr:211), sent its own way,
        // can reach the seller once the payment is received (fr:212), and
        // took the invoice back to "payment sent" (test instance, 01/12/2026).
        foreach (is_array($events) ? $events : [] as $event) {
            if (is_array($event) && self::PAID_STATUS_CODE === ($event['status_code'] ?? null)) {
                return self::PAID_STATUS_CODE;
            }
        }

        $statusCode = self::latestEvent($events)['status_code'] ?? null;

        return is_string($statusCode) ? $statusCode : null;
    }

    /**
     * The most recent event itself, ordered as {@see latestStatusCode()}
     * explains — for what came with the status, such as a dispute's reason.
     *
     * @return array<mixed>|null
     */
    public static function latestEvent(mixed $events): ?array
    {
        if (! is_array($events) || $events === []) {
            return null;
        }

        usort($events, static fn (mixed $a, mixed $b): int => (is_array($a) ? $a['id'] ?? 0 : 0) <=> (is_array($b) ? $b['id'] ?? 0 : 0));

        $latest = $events[array_key_last($events)];

        return is_array($latest) ? $latest : null;
    }

    /**
     * @param array<string, mixed> $item one element of `GET /v1.beta/invoices`'
     *                                   `data`, with `expand[]=en_invoice` applied
     */
    private function mapIncomingInvoice(array $item): ReceivedElectronicInvoiceData
    {
        $enInvoice = is_array($item['en_invoice'] ?? null) ? $item['en_invoice'] : [];
        $seller = is_array($enInvoice['seller'] ?? null) ? $enInvoice['seller'] : [];
        $totals = is_array($enInvoice['totals'] ?? null) ? $enInvoice['totals'] : [];

        return new ReceivedElectronicInvoiceData(
            externalReference: (string) ($item['id'] ?? ''),
            invoiceNumber: is_string($enInvoice['number'] ?? null) ? $enInvoice['number'] : null,
            sellerName: is_string($seller['name'] ?? null) ? $seller['name'] : null,
            sellerIdentifier: $this->sellerIdentifier($seller),
            issueDate: $this->parseDate($enInvoice['issue_date'] ?? null),
            totalAmount: $this->toMinorUnits($totals['amount_due_for_payment'] ?? null),
            currencyCode: is_string($enInvoice['currency_code'] ?? null) ? $enInvoice['currency_code'] : null,
            statusCode: self::latestStatusCode($item['events'] ?? null),
            taxAmount: $this->toMinorUnits(is_array($totals['total_vat_amount'] ?? null) ? ($totals['total_vat_amount']['value'] ?? null) : null),
            supplyType: $this->supplyType($enInvoice),
            supplierVatOnDebits: in_array($enInvoice['vat_point_date_code'] ?? null, self::VAT_ON_INVOICE_DATE_CODES, true),
            documentTypeCode: is_numeric($enInvoice['type_code'] ?? null) ? (int) $enInvoice['type_code'] : null,
            precedingInvoiceNumber: $this->precedingInvoiceNumber($enInvoice),
        );
    }

    /**
     * The invoice a credit note corrects (BG-3, BT-25): the first one named.
     *
     * @param array<mixed> $enInvoice
     */
    private function precedingInvoiceNumber(array $enInvoice): ?string
    {
        $references = $enInvoice['preceding_invoice_references'] ?? null;
        $first = is_array($references) ? ($references[0] ?? null) : null;
        $reference = is_array($first) ? ($first['reference'] ?? null) : null;

        return is_string($reference) && '' !== trim($reference) ? trim($reference) : null;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws SuperPdpApiException
     */
    public function respond(array $config, string $externalReference, ReceiptResponse $response, ?ResponseReason $reason = null, ?string $comment = null): void
    {
        if (! $this->tokens->hasCredentials($config)) {
            throw new SuperPdpApiException('einvoicing.provider.super_pdp.missing_credentials');
        }

        try {
            $this->client->createInvoiceEvent(
                $this->tokens->accessToken($config),
                (int) $externalReference,
                $response->value,
                $reason?->value,
                $comment,
            );
        } catch (SuperPdpApiException $e) {
            $this->logger->error('SUPER PDP did not take the answer to a received invoice.', ['exception' => $e, 'invoice' => $externalReference]);

            throw new SuperPdpApiException($this->forbiddenReason($config, $e), $e->getApiCode(), $e);
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param list<ReportedTransaction>                      $transactions
     *
     * @throws SuperPdpApiException
     */
    public function reportTransactions(array $config, array $transactions): array
    {
        return $this->report($config, fn (string $token): array => $this->client->createB2cTransactions($token, array_map(
            static fn (ReportedTransaction $transaction): array => array_filter([
                'date' => $transaction->date->format('Y-m-d'),
                'currency' => $transaction->currency,
                'category_code' => $transaction->category,
                'role_code' => 'SE',
                'tax_exclusive_amount' => $transaction->taxExclusiveAmount,
                'tax_total' => $transaction->taxTotal,
                'tax_subtotals' => array_map(
                    static fn (string $rate, array $subtotal): array => ['tax_percent' => $rate, 'taxable_amount' => $subtotal['taxable'], 'tax_total' => $subtotal['tax']],
                    array_keys($transaction->subtotals),
                    array_values($transaction->subtotals),
                ),
                'tax_due_date_type_code' => $transaction->taxDueDateTypeCode,
            ], static fn (mixed $value): bool => null !== $value),
            $transactions,
        )));
    }

    /**
     * @param array<string, mixed> $config
     * @param list<ReportedPayment>                          $payments
     *
     * @throws SuperPdpApiException
     */
    public function reportPayments(array $config, array $payments): array
    {
        return $this->report($config, fn (string $token): array => $this->client->createB2cPayments($token, array_map(
            static fn (ReportedPayment $payment): array => [
                'date' => $payment->date->format('Y-m-d'),
                'subtotals' => array_map(
                    static fn (string $rate, string $amount): array => ['tax_percent' => $rate, 'amount' => $amount, 'currency_code' => $payment->currency],
                    array_keys($payment->amounts),
                    array_values($payment->amounts),
                ),
            ],
            $payments,
        )));
    }

    public function reportForeignInvoice(array $config, ReportedInvoice $invoice): array
    {
        $date = $invoice->date->format('Y-m-d');
        $present = static fn (mixed $value): bool => null !== $value && [] !== $value;

        $data = array_filter([
            'direction' => 'out',
            'number' => $invoice->number,
            'issue_date' => $date,
            'type_code' => $invoice->type,
            'currency_code' => $invoice->currency,
            'due_date' => $invoice->dueDate?->format('Y-m-d'),
            // Only the option for VAT on debits has to be stated (rule G1.44).
            'tax_due_date_type_code' => $invoice->vatOnDebits ? '3' : null,
            // Mixed goods and services go as services, as on the Factur-X.
            'business_process' => ['id' => $invoice->goodsOnly ? 'B1' : 'S1', 'type_id' => 'urn.cpro.gouv.fr:1p0:ereporting'],
            'references' => null === $invoice->creditedNumber ? null : [array_filter(['ref_id' => $invoice->creditedNumber, 'issue_date' => $invoice->creditedDate?->format('Y-m-d')], $present)],
            'seller' => self::foreignParty('FR', $invoice->sellerSiren, '0002', $invoice->sellerVatNumber),
            'buyer' => self::foreignParty($invoice->buyerCountry, $invoice->buyerId, $invoice->buyerIdScheme, $invoice->buyerVatNumber),
            'deliveries' => $invoice->deliveryDate instanceof DateTimeImmutable ? [['date' => $invoice->deliveryDate->format('Y-m-d')]] : null,
            'allowance_or_charges' => array_map(
                static fn (array $allowance): array => ['charge_indicator' => false, 'amount' => $allowance['amount'], 'tax_category_code' => $allowance['category'], 'tax_percent' => $allowance['rate']],
                $invoice->allowances,
            ),
            'total' => ['tax_exclusive_amount' => $invoice->taxExclusiveAmount, 'tax_amount' => $invoice->taxTotal, 'currency_code' => 'EUR'],
            'tax_subtotals' => array_map(
                static fn (array $subtotal): array => [
                    'taxable_amount' => $subtotal['taxable'],
                    'tax_amount' => $subtotal['tax'],
                    'tax_category' => array_filter([
                        'code' => $subtotal['category'],
                        'percent' => $subtotal['rate'],
                        'exemption_reason' => $subtotal['reason'],
                        'exemption_reason_code' => $subtotal['reasonCode'],
                    ], $present),
                ],
                $invoice->subtotals,
            ),
            'lines' => array_map(
                static fn (array $line): array => ['product_name' => $line['name'], 'billed_quantity' => $line['quantity'], 'billed_quantity_unit_code' => $line['unit'], 'price' => ['amount' => $line['price']]],
                $invoice->lines,
            ),
        ], $present) + ['notes' => array_map(
            static fn (string $subject, string $content): array => ['subject' => $subject, 'content' => $content],
            array_keys(FacturXInvoiceBuilder::LEGAL_NOTES),
            array_values(FacturXInvoiceBuilder::LEGAL_NOTES),
        )];

        return $this->report($config, function (string $token) use ($data, $invoice, $date): array {
            // SUPER PDP stores the same invoice twice if asked to, and the
            // administration refuses the second: an answer lost on the way
            // must not make a duplicate of the next attempt.
            foreach ($this->client->listB2bIntInvoices($token)['data'] ?? [] as $stored) {
                if (is_array($stored) && 'out' === ($stored['direction'] ?? null) && $invoice->number === ($stored['number'] ?? null) && $date === ($stored['issue_date'] ?? null)) {
                    return ['data' => [$stored]];
                }
            }

            return $this->client->createB2bIntInvoice($token, $data);
        });
    }

    public function reportForeignPurchase(array $config, ReportedPurchase $purchase): array
    {
        $date = $purchase->date->format('Y-m-d');
        $present = static fn (mixed $value): bool => null !== $value && [] !== $value;

        $data = array_filter([
            // The company is the buyer: the invoice came in.
            'direction' => 'in',
            'number' => $purchase->number,
            'issue_date' => $date,
            'type_code' => $purchase->type,
            'currency_code' => $purchase->currency,
            'due_date' => $purchase->dueDate?->format('Y-m-d'),
            'tax_due_date_type_code' => $purchase->vatOnDebits ? '3' : null,
            'business_process' => ['id' => $purchase->goodsOnly ? 'B1' : 'S1', 'type_id' => 'urn.cpro.gouv.fr:1p0:ereporting'],
            'references' => null === $purchase->creditedNumber ? null : [array_filter(['ref_id' => $purchase->creditedNumber, 'issue_date' => $purchase->creditedDate?->format('Y-m-d')], $present)],
            'seller' => self::foreignParty($purchase->sellerCountry, $purchase->sellerId, $purchase->sellerIdScheme, $purchase->sellerVatNumber),
            'buyer' => self::foreignParty('FR', $purchase->buyerSiren, '0002', $purchase->buyerVatNumber),
            'total' => ['tax_exclusive_amount' => $purchase->taxExclusiveAmount, 'tax_amount' => $purchase->taxTotal, 'currency_code' => 'EUR'],
            'tax_subtotals' => array_map(
                static fn (array $subtotal): array => [
                    'taxable_amount' => $subtotal['taxable'],
                    'tax_amount' => $subtotal['tax'],
                    'tax_category' => ['code' => $subtotal['category'], 'percent' => $subtotal['rate']],
                ],
                $purchase->subtotals,
            ),
        ], $present) + ['notes' => []];

        return $this->report($config, function (string $token) use ($data, $purchase, $date): array {
            // Stored twice if sent twice, as a sale is: an answer lost on the
            // way must not make a duplicate of the next attempt.
            foreach ($this->client->listB2bIntInvoices($token)['data'] ?? [] as $stored) {
                if (is_array($stored) && 'in' === ($stored['direction'] ?? null) && $purchase->number === ($stored['number'] ?? null) && $date === ($stored['issue_date'] ?? null) && $purchase->sellerId === ($stored['seller']['company_id'] ?? null)) {
                    return ['data' => [$stored]];
                }
            }

            return $this->client->createB2bIntInvoice($token, $data);
        });
    }

    public function reportForeignPayment(array $config, string $number, DateTimeImmutable $date, ReportedPayment $payment): array
    {
        return $this->report($config, fn (string $token): array => $this->client->createB2bIntPayment($token, [
            'role_code' => 'SE',
            'invoice_number' => $number,
            'issue_date' => $date->format('Y-m-d'),
            'payment_date' => $payment->date->format('Y-m-d'),
            'subtotals' => array_map(
                static fn (string $rate, string $amount): array => ['tax_percent' => $rate, 'amount' => $amount, 'currency_code' => $payment->currency],
                array_keys($payment->amounts),
                array_values($payment->amounts),
            ),
        ]));
    }

    /**
     * @return array<string, string>
     */
    private static function foreignParty(string $country, string $id, string $scheme, ?string $vatNumber): array
    {
        return ['country' => $country, 'company_id' => $id, 'company_id_scheme_id' => $scheme]
            + (null === $vatNumber ? [] : ['tax_registration_id' => $vatNumber, 'tax_registration_id_qualifying_id' => 'VAT']);
    }

    /**
     * fr:212 with the amount received by VAT rate ("MEN", tax included).
     * Once per payment: a second one on the same invoice adds to the first.
     *
     * @param array<string, mixed> $config
     *
     * @throws SuperPdpApiException
     */
    public function reportPaymentReceived(array $config, string $invoiceReference, ReportedPayment $payment): array
    {
        return $this->report($config, fn (string $token): array => ['data' => [$this->client->createInvoiceEvent(
            $token,
            (int) $invoiceReference,
            'fr:212',
            reportedData: array_map(
                static fn (string $rate, string $amount): array => [
                    'type_code' => 'MEN',
                    'amount' => $amount,
                    'currency_code' => $payment->currency,
                    'date' => $payment->date->format('Y-m-d'),
                    'value_percent' => $rate,
                ],
                array_keys($payment->amounts),
                array_values($payment->amounts),
            ),
        )]]);
    }

    /**
     * fr:211 with the amount paid ("MPA"), as the sandbox took it on
     * 06/10/2026. Once per payment.
     *
     * @param array<string, mixed> $config
     *
     * @throws SuperPdpApiException
     */
    public function reportPaymentSent(array $config, string $invoiceReference, DateTimeImmutable $date, string $currency, string $amount): array
    {
        return $this->report($config, fn (string $token): array => ['data' => [$this->client->createInvoiceEvent(
            $token,
            (int) $invoiceReference,
            'fr:211',
            reportedData: [[
                'type_code' => 'MPA',
                'amount' => $amount,
                'currency_code' => $currency,
                'date' => $date->format('Y-m-d'),
            ]],
        )]]);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return list<DeclaredReport>
     *
     * @throws SuperPdpApiException
     */
    public function declarations(array $config): array
    {
        $token = $this->authorised($config);
        $declarations = [];
        $after = null;

        do {
            $page = $this->client->listEreportings($token, $after);
            $rows = is_array($page['data'] ?? null) ? $page['data'] : [];

            foreach ($rows as $row) {
                if (! is_array($row) || ! is_int($row['id'] ?? null)) {
                    continue;
                }

                $after = $row['id'];
                $declaration = $this->declaration($row);

                if ($declaration instanceof DeclaredReport) {
                    $declarations[] = $declaration;
                }
            }
        } while (true === ($page['has_more'] ?? false) && [] !== $rows);

        return $declarations;
    }

    /**
     * @param array<string, mixed>    $config
     * @param 'transaction'|'payment' $kind
     *
     * @throws SuperPdpApiException
     */
    public function preview(array $config, string $kind, DateTimeImmutable $date): ?ReportPreview
    {
        return $this->previewParser->parse($kind, $this->client->previewEreporting($this->authorised($config), $kind, $date));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function declaration(array $row): ?DeclaredReport
    {
        $kind = $row['kind'] ?? null;
        $start = is_string($row['start_period'] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d', $row['start_period']) : false;
        $end = is_string($row['end_period'] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d', $row['end_period']) : false;

        if (! in_array($kind, ['transaction', 'payment'], true) || false === $start || false === $end) {
            return null;
        }

        // The latest event is where the declaration stands.
        $status = null;
        $statusAt = null;

        foreach (is_array($row['events'] ?? null) ? $row['events'] : [] as $event) {
            if (! is_array($event) || ! is_string($event['status_code'] ?? null)) {
                continue;
            }

            try {
                $at = new DateTimeImmutable(is_string($event['created_at'] ?? null) ? $event['created_at'] : 'now');
            } catch (Throwable) {
                continue;
            }

            if (null === $statusAt || $at >= $statusAt) {
                $status = $event['status_code'];
                $statusAt = $at;
            }
        }

        return new DeclaredReport((string) $row['id'], $kind, $start, $end, $status, $statusAt);
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws SuperPdpApiException
     */
    private function authorised(array $config): string
    {
        if (! $this->tokens->hasCredentials($config)) {
            throw new SuperPdpApiException('einvoicing.provider.super_pdp.missing_credentials');
        }

        try {
            return $this->tokens->accessToken($config);
        } catch (SuperPdpApiException $e) {
            throw new SuperPdpApiException($this->forbiddenReason($config, $e), $e->getApiCode(), $e);
        }
    }

    /**
     * @param array<string, mixed>   $config
     * @param callable(string): array<string, mixed>            $call
     *
     * @return list<string>
     *
     * @throws SuperPdpApiException
     */
    private function report(array $config, callable $call): array
    {
        if (! $this->tokens->hasCredentials($config)) {
            throw new SuperPdpApiException('einvoicing.provider.super_pdp.missing_credentials');
        }

        try {
            $response = $call($this->tokens->accessToken($config));
        } catch (SuperPdpApiException $e) {
            $this->logger->error('SUPER PDP did not take the e-reporting data.', ['exception' => $e]);

            throw new SuperPdpApiException($this->forbiddenReason($config, $e), $e->getApiCode(), $e);
        }

        $ids = [];

        foreach (is_array($response['data'] ?? null) ? $response['data'] : [] as $stored) {
            if (is_array($stored) && (is_int($stored['id'] ?? null) || is_string($stored['id'] ?? null))) {
                $ids[] = (string) $stored['id'];
            }
        }

        return $ids;
    }

    /**
     * Goods or services, from the billing framework code (BT-23): "B…" is
     * goods, "S…" services. "M…" — both — has no single answer and leaves it
     * to the bill's default, services, whose VAT is deducted on payment: the
     * later of the two dates, and so never too early.
     *
     * @param array<string, mixed> $enInvoice
     */
    private function supplyType(array $enInvoice): ?SupplyType
    {
        $control = is_array($enInvoice['process_control'] ?? null) ? $enInvoice['process_control'] : [];
        $code = is_string($control['business_process_type'] ?? null) ? $control['business_process_type'] : '';

        return match ($code[0] ?? '') {
            'B' => SupplyType::Goods,
            'S' => SupplyType::Services,
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $seller
     */
    private function sellerIdentifier(array $seller): ?string
    {
        $identifiers = $seller['identifiers'] ?? null;

        if (is_array($identifiers) && is_array($identifiers[0] ?? null) && is_string($identifiers[0]['value'] ?? null)) {
            return $identifiers[0]['value'];
        }

        $legal = $seller['legal_registration_identifier'] ?? null;

        return is_array($legal) && is_string($legal['value'] ?? null) ? $legal['value'] : null;
    }

    private function parseDate(mixed $date): ?DateTimeImmutable
    {
        if (! is_string($date) || $date === '') {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false ? $parsed : null;
    }

    /**
     * EN16931 amounts are decimal strings in major units (e.g. "1234.56") — every
     * other amount in this app is minor units (cents), so this converts between
     * the two the way {@see \Augias\ElectronicInvoicingBundle\Provider\SuperPdp\FacturXInvoiceBuilder::minorToFloat()}
     * does in the opposite direction.
     */
    private function toMinorUnits(mixed $amount): ?BigNumber
    {
        if (! is_string($amount) || $amount === '') {
            return null;
        }

        try {
            return BigDecimal::of($amount)->withPointMovedRight(2)->toScale(0, RoundingMode::HalfUp)->toBigInteger();
        } catch (Throwable) {
            return null;
        }
    }
}
