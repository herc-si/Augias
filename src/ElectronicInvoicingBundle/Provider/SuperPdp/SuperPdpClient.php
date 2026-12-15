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

use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;
use function http_build_query;
use function is_array;
use function is_int;
use function is_string;
use function rtrim;
use function sprintf;

/**
 * Thin wrapper around SUPER PDP's REST API (https://api.superpdp.tech,
 * documented at https://www.superpdp.tech/openapi/#superpdp).
 *
 * Auth is OAuth 2.1, one of two ways. With client_credentials — a company's
 * own application — a fresh token is requested for every call rather than
 * cached, since electronic-invoice submissions/status checks are
 * low-frequency operations for a self-hosted invoicing app. With the
 * authorization code flow — the deployment's application, which a company
 * connects its account to — tokens are kept and refreshed, see
 * {@see SuperPdpAccessTokens}.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Provider\SuperPdp\SuperPdpClientTest
 */
final readonly class SuperPdpClient
{
    private const string BASE_URL = 'https://api.superpdp.tech';

    private string $apiUrl;

    /**
     * @param string $apiUrl Where this server's calls go. SUPER PDP accepts
     *                       only addresses in the European Union from
     *                       20/12/2026; a server elsewhere (Switzerland
     *                       included) calls https://euproxy.superpdp.tech,
     *                       the reverse proxy SUPER PDP runs for that. Empty:
     *                       the API itself.
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'AUGIAS_SUPER_PDP_API_URL')]
        string $apiUrl = '',
    ) {
        $this->apiUrl = $apiUrl === '' ? self::BASE_URL : rtrim($apiUrl, '/');
    }

    /**
     * @throws SuperPdpApiException
     */
    public function getAccessToken(string $clientId, string $clientSecret): string
    {
        $response = $this->request('POST', '/oauth2/token', [
            'body' => [
                'grant_type' => 'client_credentials',
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ],
        ]);

        $token = $response['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new SuperPdpApiException('SUPER PDP did not return an access token.');
        }

        return $token;
    }

    /**
     * Where to send the user to connect their SUPER PDP account to the
     * deployment's application: they sign in or sign up there, have their
     * company verified, and agree; SUPER PDP then sends them back to
     * $redirectUri with a code.
     *
     * The e-mail and SIREN, when given, are filled in for them.
     *
     * Always on SUPER PDP itself, whatever the API URL: it is the user's
     * browser that goes there, not this server.
     *
     * @param string $codeChallenge PKCE, S256 — OAuth 2.1 requires it
     */
    public function authorizationUrl(string $clientId, string $redirectUri, string $state, string $codeChallenge, ?string $email = null, ?string $siren = null): string
    {
        $query = [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ];

        if (null !== $email && '' !== $email) {
            $query['login_hint'] = $email;
        }

        // The two go together, or not at all.
        if (null !== $siren && '' !== $siren) {
            $query['superpdp_company_number'] = $siren;
            $query['superpdp_company_number_scheme'] = 'fr_siren';
        }

        return self::BASE_URL . '/oauth2/authorize?' . http_build_query($query);
    }

    /**
     * Trades the code SUPER PDP sent the user back with for the company's
     * tokens. The code works once, and only with the same redirect URI and
     * the PKCE verifier behind the challenge.
     *
     * @throws SuperPdpApiException
     */
    public function exchangeAuthorizationCode(string $clientId, string $clientSecret, string $code, string $redirectUri, string $codeVerifier, DateTimeImmutable $now): SuperPdpTokens
    {
        return SuperPdpTokens::fromResponse($this->request('POST', '/oauth2/token', [
            'body' => [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
                'code_verifier' => $codeVerifier,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ],
        ]), $now);
    }

    /**
     * A new access token, and a new refresh token in place of $refreshToken,
     * which stops working: OAuth 2.1 rotates it on every use.
     *
     * @throws SuperPdpApiException
     */
    public function refreshTokens(string $clientId, string $clientSecret, string $refreshToken, DateTimeImmutable $now): SuperPdpTokens
    {
        return SuperPdpTokens::fromResponse($this->request('POST', '/oauth2/token', [
            'body' => [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ],
        ]), $now);
    }

    /**
     * Withdraws a refresh token (RFC 7009), and with it every access token
     * it gave.
     *
     * @throws SuperPdpApiException
     */
    public function revokeToken(string $clientId, string $clientSecret, string $refreshToken): void
    {
        try {
            $this->httpClient->request('POST', $this->apiUrl . '/oauth2/revoke', [
                'body' => [
                    'token' => $refreshToken,
                    'token_type_hint' => 'refresh_token',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ],
            ])->getContent();
        } catch (ExceptionInterface $e) {
            throw new SuperPdpApiException('Could not revoke the SUPER PDP token: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * Sends a lifecycle status for an invoice — for a received one, the
     * buyer's answer: fr:205 accepted, fr:210 refused; for a sent one,
     * fr:212 paid, with what was received. SUPER PDP queues it and carries
     * it to the other party's platform.
     *
     * @param list<array<string, string>> $reportedData MDG-43, e.g. the amounts received
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    public function createInvoiceEvent(string $accessToken, int $invoiceId, string $statusCode, ?string $reasonCode = null, ?string $note = null, array $reportedData = []): array
    {
        $payload = ['invoice_id' => $invoiceId, 'status_code' => $statusCode];
        $detail = [];

        // MDT-113, a normalised code; MDT-114 and notes carry the words.
        if (null !== $reasonCode) {
            $detail['reason'] = $reasonCode;
        }

        if (null !== $note && '' !== $note) {
            $detail['notes'] = [['contents' => [['content' => $note]]]];
        }

        if ([] !== $reportedData) {
            $detail['reported_data'] = $reportedData;
        }

        if ([] !== $detail) {
            $payload['details'] = [$detail];
        }

        return $this->request('POST', '/v1.beta/invoice_events', [
            'auth_bearer' => $accessToken,
            'json' => $payload,
        ]);
    }

    /**
     * Files sales to private individuals for e-reporting. SUPER PDP stores
     * them and aggregates them for the tax administration on the schedule
     * the company's VAT regime sets.
     *
     * @param list<array<string, mixed>> $transactions
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    public function createB2cTransactions(string $accessToken, array $transactions): array
    {
        return $this->request('POST', '/v1.beta/b2c_transactions', [
            'auth_bearer' => $accessToken,
            'json' => ['data' => $transactions],
        ]);
    }

    /**
     * @param list<array<string, mixed>> $payments
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    public function createB2cPayments(string $accessToken, array $payments): array
    {
        return $this->request('POST', '/v1.beta/b2c_payments', [
            'auth_bearer' => $accessToken,
            'json' => ['data' => $payments],
        ]);
    }

    /**
     * Files one invoice or credit note to a business abroad for e-reporting.
     *
     * @param array<string, mixed> $invoice
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    public function createB2bIntInvoice(string $accessToken, array $invoice): array
    {
        return $this->request('POST', '/v1.beta/b2bint_invoices', [
            'auth_bearer' => $accessToken,
            'json' => ['data' => [$invoice]],
        ]);
    }

    /**
     * The invoices to businesses abroad filed last, newest first.
     *
     * @return array<string, mixed> `data` (list) and `has_more`
     *
     * @throws SuperPdpApiException
     */
    public function listB2bIntInvoices(string $accessToken): array
    {
        return $this->request('GET', '/v1.beta/b2bint_invoices', [
            'auth_bearer' => $accessToken,
            'query' => ['order' => 'desc', 'limit' => 1000],
        ]);
    }

    /**
     * @param array<string, mixed> $payment
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    public function createB2bIntPayment(string $accessToken, array $payment): array
    {
        return $this->request('POST', '/v1.beta/b2bint_payments', [
            'auth_bearer' => $accessToken,
            'json' => ['data' => [$payment]],
        ]);
    }

    /**
     * The e-reporting declarations SUPER PDP built from what it was given and
     * sent to the tax administration, as the seller, oldest first.
     *
     * @return array<string, mixed> `data` (list) and `has_more`
     *
     * @throws SuperPdpApiException
     */
    public function listEreportings(string $accessToken, ?int $startingAfterId = null): array
    {
        return $this->request('GET', '/v1.beta/ereportings', [
            'auth_bearer' => $accessToken,
            'query' => array_filter([
                'role_code' => 'SE',
                'order' => 'asc',
                'limit' => 1000,
                'starting_after_id' => $startingAfterId,
            ], static fn (mixed $value): bool => null !== $value),
        ]);
    }

    /**
     * What the next declaration of this kind will carry, for the period that
     * holds $date: the XML report as it would go out, or an empty string when
     * there is nothing in it yet.
     *
     * @param 'transaction'|'payment' $kind
     *
     * @throws SuperPdpApiException
     */
    public function previewEreporting(string $accessToken, string $kind, DateTimeImmutable $date): string
    {
        return $this->requestRaw('GET', '/v1.beta/ereportings/preview', [
            'auth_bearer' => $accessToken,
            'query' => ['kind' => $kind, 'role_code' => 'SE', 'date' => $date->format('Y-m-d')],
        ])['content'];
    }

    /**
     * The e-invoicing addresses registered for the company behind the
     * credentials, e.g. "0225:315143296_92568".
     *
     * @return list<string>
     *
     * @throws SuperPdpApiException
     */
    public function getOwnAddresses(string $accessToken): array
    {
        return $this->identifiers($this->request('GET', '/v1.beta/directory_entries', ['auth_bearer' => $accessToken]));
    }

    /**
     * The e-invoicing addresses the French directory lists for a SIREN — where
     * an invoice to that company can be delivered. Empty for a company the
     * directory does not know, and for every sandbox company.
     *
     * @return list<string>
     *
     * @throws SuperPdpApiException
     */
    public function findAddresses(string $accessToken, string $siren): array
    {
        return $this->identifiers($this->request('GET', '/v1.beta/french_directory/entries', [
            'auth_bearer' => $accessToken,
            'query' => ['number' => $siren],
        ]));
    }

    /**
     * @param array<string, mixed> $listing
     *
     * @return list<string>
     */
    private function identifiers(array $listing): array
    {
        $identifiers = [];

        foreach (is_array($listing['data'] ?? null) ? $listing['data'] : [] as $entry) {
            if (is_array($entry) && is_string($entry['identifier'] ?? null) && '' !== $entry['identifier']) {
                $identifiers[] = $entry['identifier'];
            }
        }

        return $identifiers;
    }

    /**
     * Ends the OAuth session of the account this token belongs to: SUPER PDP's
     * advice for an account leaving the software (support, 01/12/2026),
     * besides revoking the refresh token.
     *
     * @throws SuperPdpApiException
     */
    public function deleteSession(string $accessToken): void
    {
        try {
            $this->httpClient->request('DELETE', $this->apiUrl . '/v1.beta/oauth2_sessions/me', [
                'auth_bearer' => $accessToken,
            ])->getContent();
        } catch (ExceptionInterface $e) {
            throw new SuperPdpApiException('Could not end the SUPER PDP session: ' . $e->getMessage(), previous: $e);
        }
    }

    /**
     * The current OAuth2 session, notably `company_verification_status`:
     * `verified`, `needs_review` or `failed`. The one route that still
     * answers while the company is not verified — every other returns 403.
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    public function getSession(string $accessToken): array
    {
        return $this->request('GET', '/v1.beta/oauth2_sessions/me', [
            'auth_bearer' => $accessToken,
        ]);
    }

    /**
     * The company behind the credentials: its environment (`sandbox` or
     * `production`), identity, VAT regime and option for VAT on debits.
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    public function getCompany(string $accessToken): array
    {
        return $this->request('GET', '/v1.beta/companies/me', [
            'auth_bearer' => $accessToken,
        ]);
    }

    /**
     * Sets the company's VAT regime (which fixes its e-reporting schedule)
     * and its option for VAT on debits.
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    public function updateVatSettings(string $accessToken, string $vatRegime, bool $vatOnDebits): array
    {
        return $this->request('PATCH', '/v1.beta/companies', [
            'auth_bearer' => $accessToken,
            'json' => ['vat_regime' => $vatRegime, 'has_vat_on_debits' => $vatOnDebits],
        ]);
    }

    /**
     * Uploads a Factur-X invoice (or CII/UBL XML) for asynchronous processing.
     *
     * $processingRule is left null by default: SUPER PDP computes it (B2B, B2C,
     * B2BInt, ...) from the document itself, and only errors out if we pass a
     * value that disagrees with what it computed — since we can't reliably
     * predict that computation ourselves (it depends on directory lookups on
     * their end), it's safer to let them decide than to force one.
     *
     * @return array<string, mixed> the decoded invoice_overview response, notably its `id`
     *
     * @throws SuperPdpApiException
     */
    public function sendInvoice(string $accessToken, string $documentContent, string $externalId, ?string $processingRule = null): array
    {
        $query = ['external_id' => $externalId];

        if ($processingRule !== null) {
            $query['processing_rule'] = $processingRule;
        }

        return $this->request('POST', '/v1.beta/invoices', [
            'auth_bearer' => $accessToken,
            'headers' => ['Content-Type' => 'application/pdf'],
            'query' => $query,
            'body' => $documentContent,
        ]);
    }

    /**
     * @return array<string, mixed> the decoded invoice_overview response, notably its `events`
     *
     * @throws SuperPdpApiException
     */
    public function getInvoice(string $accessToken, string $superPdpInvoiceId): array
    {
        return $this->request('GET', '/v1.beta/invoices/' . $superPdpInvoiceId, [
            'auth_bearer' => $accessToken,
        ]);
    }

    /**
     * Lists invoices received BY this company (`direction: in`), oldest first, with
     * their `en_invoice` data expanded so the caller doesn't need a second request
     * per invoice. $startingAfterId (SUPER PDP's own incrementing invoice id, not
     * our external_reference) resumes a previous listing — null starts from the
     * beginning.
     *
     * @return array<string, mixed> the decoded list_invoices response
     *
     * @throws SuperPdpApiException
     */
    public function listIncomingInvoices(string $accessToken, ?int $startingAfterId = null): array
    {
        $query = [
            'direction' => 'in',
            'order' => 'asc',
            // en_invoice's `seller` (unlike `totals`, always included) is one of
            // the fields the API docs call out as optional on the overview shape
            // and comes back null unless separately expanded — confirmed against
            // a real received invoice during testing: `expand[]=en_invoice` alone
            // silently omitted the seller identity entirely. The same goes for
            // the invoice a credit note corrects (BT-25), which ties it to the
            // purchase it takes back: left out of the listing unless asked for
            // (sandbox, 01/12/2026), though the invoice itself carries it.
            'expand' => ['en_invoice', 'en_invoice.seller', 'en_invoice.preceding_invoice_references'],
        ];

        if ($startingAfterId !== null) {
            $query['starting_after_id'] = $startingAfterId;
        }

        return $this->request('GET', '/v1.beta/invoices', [
            'auth_bearer' => $accessToken,
            'query' => $query,
        ]);
    }

    /**
     * Downloads the human-readable Factur-X PDF for a received invoice.
     *
     * @return array{content: string, content_type: string}
     *
     * @throws SuperPdpApiException
     */
    public function downloadInvoiceDocument(string $accessToken, string $superPdpInvoiceId): array
    {
        return $this->requestRaw('GET', '/v1.beta/invoices/' . $superPdpInvoiceId, [
            'auth_bearer' => $accessToken,
            'query' => ['format' => 'factur-x'],
        ]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     *
     * @throws SuperPdpApiException
     */
    private function request(string $method, string $path, array $options): array
    {
        try {
            $response = $this->httpClient->request($method, $this->apiUrl . $path, $options);

            // Default $throw=true: a 4xx/5xx must raise HttpExceptionInterface here so
            // extractError() below can surface the API's http_ko message, instead of
            // silently returning its error body as if it were a successful response.
            return $response->toArray();
        } catch (TransportException $e) {
            throw new SuperPdpApiException('Could not reach the SUPER PDP API: ' . $e->getMessage(), previous: $e);
        } catch (ExceptionInterface $e) {
            [$message, $code, $oauthError] = $this->extractError($e);

            throw new SuperPdpApiException($message, $code, $e, $e instanceof HttpExceptionInterface ? $e->getResponse()->getStatusCode() : null, $oauthError);
        }
    }

    /**
     * Same error handling as request(), for endpoints returning a raw binary
     * body (a PDF/XML document) rather than JSON.
     *
     * @param array<string, mixed> $options
     *
     * @return array{content: string, content_type: string}
     *
     * @throws SuperPdpApiException
     */
    private function requestRaw(string $method, string $path, array $options): array
    {
        try {
            $response = $this->httpClient->request($method, $this->apiUrl . $path, $options);

            return [
                'content' => $response->getContent(),
                'content_type' => $response->getHeaders()['content-type'][0] ?? 'application/octet-stream',
            ];
        } catch (TransportException $e) {
            throw new SuperPdpApiException('Could not reach the SUPER PDP API: ' . $e->getMessage(), previous: $e);
        } catch (ExceptionInterface $e) {
            [$message, $code, $oauthError] = $this->extractError($e);

            throw new SuperPdpApiException($message, $code, $e, $e instanceof HttpExceptionInterface ? $e->getResponse()->getStatusCode() : null, $oauthError);
        }
    }

    /**
     * The API's own `http_ko` shape, or the token endpoint's OAuth one
     * (`error`, `error_description`).
     *
     * @return array{0: string, 1: ?int, 2: ?string}
     */
    private function extractError(ExceptionInterface $e): array
    {
        if (! $e instanceof HttpExceptionInterface) {
            return [$e->getMessage(), null, null];
        }

        try {
            $content = $e->getResponse()->toArray(false);
        } catch (Throwable) {
            return [$e->getMessage(), null, null];
        }

        $oauthError = is_string($content['error'] ?? null) ? $content['error'] : null;
        $message = match (true) {
            is_string($content['message'] ?? null) => $content['message'],
            is_string($content['error_description'] ?? null) => $content['error_description'],
            null !== $oauthError => $oauthError,
            default => $e->getMessage(),
        };
        $code = is_int($content['code'] ?? null) ? $content['code'] : null;

        return [$code !== null ? sprintf('%s [%d]', $message, $code) : $message, $code, $oauthError];
    }
}
