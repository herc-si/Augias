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

namespace Augias\ElectronicInvoicingBundle\Tests\Provider;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Entity\SuperPdpAuthorization;
use Augias\ElectronicInvoicingBundle\Enum\AccountVerification;
use Augias\ElectronicInvoicingBundle\Enum\ElectronicInvoiceProcessingStatus;
use Augias\ElectronicInvoicingBundle\Enum\ReceiptResponse;
use Augias\ElectronicInvoicingBundle\Enum\ResponseReason;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicInvoiceVatSettingsException;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpApplication;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\TokenCipher;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdpProvider;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Test\Factory\TaxIdentifierFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use function array_unique;
use function array_values;
use function json_decode;
use function json_encode;
use function str_contains;
use function str_ends_with;

#[CoversClass(SuperPdpProvider::class)]
final class SuperPdpProviderTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testSendUploadsTheInvoiceAndReturnsTheSuperPdpId(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token', 'expires_in' => 3600])),
            // The directory, asked for both addresses: nothing listed.
            static fn (): MockResponse => new MockResponse((string) json_encode(['data' => []])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['data' => []])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['id' => 4242, 'events' => []])),
        ]));

        $invoice = $this->createEligibleInvoice();

        $result = self::getContainer()->get(SuperPdpProvider::class)->send($invoice, [
            'client_id' => 'id',
            'client_secret' => 'secret',
        ]);

        self::assertTrue($result->success);
        self::assertSame('4242', $result->externalReference);
        // Sent all the same, and the user is told no status can reach it.
        self::assertSame(SuperPdpProvider::BUYER_NOT_IN_DIRECTORY, $result->message);
    }

    public function testSendReturnsAFailureWhenCredentialsAreMissing(): void
    {
        $invoice = $this->createEligibleInvoice();

        $result = self::getContainer()->get(SuperPdpProvider::class)->send($invoice, []);

        self::assertFalse($result->success);
        self::assertSame('einvoicing.provider.super_pdp.missing_credentials', $result->message);
    }

    public function testSendReturnsAFailureWhenTheApiRejectsTheDocument(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token', 'expires_in' => 3600])),
            // The directory, asked for both addresses: nothing listed.
            static fn (): MockResponse => new MockResponse((string) json_encode(['data' => []])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['data' => []])),
            static fn (): MockResponse => new MockResponse(
                (string) json_encode(['code' => 1, 'http_status_code' => 400, 'message' => 'Invalid document']),
                ['http_code' => 400],
            ),
        ]));

        $invoice = $this->createEligibleInvoice();

        $result = self::getContainer()->get(SuperPdpProvider::class)->send($invoice, [
            'client_id' => 'id',
            'client_secret' => 'secret',
        ]);

        self::assertFalse($result->success);
        self::assertStringContainsString('Invalid document', (string) $result->message);
    }

    /**
     * Nobody on the network at the client's address: said so, and where to
     * look — not the platform's Peppol document identifiers.
     */
    public function testSendExplainsThatTheClientCannotBeReachedAtItsAddress(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token', 'expires_in' => 3600])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['data' => []])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['data' => []])),
            // As SUPER PDP answered on the test instance, 06/10/2026.
            static fn (): MockResponse => new MockResponse(
                (string) json_encode(['code' => 1, 'http_status_code' => 400, 'message' => 'pre-check: receiver address <0225:000000001> does not accept this document <busdox-docid-qns::urn:peppol:doctype:pdf+xml##urn:cen.eu:en16931:2017#conformant#urn:peppol:france:billing:Factur-X:1.0::D22B>:<{{ } urn:peppol:france:billing:regulated cenbii-procid-ubl}>']),
                ['http_code' => 400],
            ),
        ]));

        $logs = new TestHandler();
        $logger = self::getContainer()->get('logger');
        self::assertInstanceOf(Logger::class, $logger);
        $logger->pushHandler($logs);

        $result = self::getContainer()->get(SuperPdpProvider::class)->send($this->createEligibleInvoice(), [
            'client_id' => 'id',
            'client_secret' => 'secret',
        ]);

        self::assertFalse($result->success);
        self::assertSame('einvoicing.provider.super_pdp.receiver_unreachable', $result->message);
        self::assertTrue($logs->hasWarningThatContains('no one to take the invoice'));
        self::assertFalse($logs->hasErrorRecords(), 'Not a fault: kept out of the error journal.');
    }

    /**
     * An unverified account is refused everywhere with a bare 403. The user is
     * told why, not shown the platform's message.
     */
    public function testSendExplainsThatTheAccountIsStillUnderReview(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token'])),
            // The directory, asked for both addresses: nothing listed.
            static fn (): MockResponse => new MockResponse((string) json_encode(['data' => []])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['data' => []])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['message' => 'Forbidden']), ['http_code' => 403]),
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token'])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['created_at' => '2026-09-25T09:58:15Z', 'company_verification_status' => 'needs_review'])),
        ]));

        $result = self::getContainer()->get(SuperPdpProvider::class)->send($this->createEligibleInvoice(), [
            'client_id' => 'id',
            'client_secret' => 'secret',
        ]);

        self::assertFalse($result->success);
        self::assertSame('einvoicing.provider.super_pdp.needs_review', $result->message);
    }

    /**
     * The shape the sandbox answered with on 25/09/2026, for an account that is
     * verified but whose VAT settings were never filled in at SUPER PDP.
     */
    public function testCheckAccountReportsTheCompanyAndWhereItsVatSettingsDisagree(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token'])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['created_at' => '2026-09-25T09:58:15Z', 'company_verification_status' => 'verified'])),
            static fn (): MockResponse => new MockResponse((string) json_encode([
                'id' => 92569,
                'env' => 'sandbox',
                'number_scheme' => 'sandbox',
                'number' => '000000002',
                'formal_name' => 'Burger Queen',
                'vat_regime' => '',
                'has_vat_on_debits' => false,
            ])),
        ]));

        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '0');
        $config->set(SystemConfig::VAT_ON_DEBITS_CONFIG_PATH, '1');
        $config->set(SystemConfig::VAT_PERIODICITY_CONFIG_PATH, '');
        $config->set(SystemConfig::DECLARATION_PERIODICITY_CONFIG_PATH, '');

        $status = self::getContainer()->get(SuperPdpProvider::class)->checkAccount(['client_id' => 'id', 'client_secret' => 'secret']);

        self::assertSame(AccountVerification::Verified, $status->verification);
        self::assertSame('Burger Queen', $status->companyName);
        self::assertTrue($status->isSandbox());
        self::assertSame([
            'einvoicing.account.warning.vat_on_debits',
            'einvoicing.account.warning.vat_regime_missing',
        ], $status->warnings);
        // Not exempt and no VAT rhythm chosen: Augias cannot name the regime,
        // and SUPER PDP holds none either.
        self::assertFalse($status->vatAlignable);
    }

    /**
     * Augias names the regime (exempt) and tells SUPER PDP, with its option
     * for VAT on debits.
     */
    public function testAlignVatSettingsTellsSuperPdpAugiasRegime(): void
    {
        $requests = [];
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$requests): MockResponse {
                $requests[] = [$method, $url, $options['body'] ?? null];

                return new MockResponse((string) json_encode(match (true) {
                    str_contains($url, '/oauth2/token') => ['access_token' => 'a-token'],
                    str_contains($url, '/oauth2_sessions/me') => ['company_verification_status' => 'verified'],
                    default => ['vat_regime' => 'monthly', 'has_vat_on_debits' => false],
                }));
            },
        ));

        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');
        $config->set(SystemConfig::VAT_ON_DEBITS_CONFIG_PATH, '0');

        $provider = self::getContainer()->get(SuperPdpProvider::class);
        $credentials = ['client_id' => 'id', 'client_secret' => 'secret'];

        $status = $provider->checkAccount($credentials);
        self::assertSame(['einvoicing.account.warning.vat_regime_mismatch'], $status->warnings);
        self::assertTrue($status->vatAlignable);

        $provider->alignVatSettings($credentials);

        $patch = array_values(array_filter($requests, static fn (array $request): bool => 'PATCH' === $request[0]));
        self::assertCount(1, $patch);
        self::assertStringEndsWith('/v1.beta/companies', $patch[0][1]);
        self::assertSame(['vat_regime' => 'vat_exemption', 'has_vat_on_debits' => false], json_decode((string) $patch[0][2], true));
    }

    /**
     * Neither Augias nor SUPER PDP knows the regime: nothing is sent.
     */
    public function testAlignVatSettingsRefusesWithoutARegime(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token'])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['vat_regime' => '', 'has_vat_on_debits' => false])),
        ]));

        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '0');
        $config->set(SystemConfig::VAT_PERIODICITY_CONFIG_PATH, '');
        $config->set(SystemConfig::DECLARATION_PERIODICITY_CONFIG_PATH, '');

        $this->expectException(ElectronicInvoiceVatSettingsException::class);
        $this->expectExceptionMessage('einvoicing.account.align.unknown_regime');

        self::getContainer()->get(SuperPdpProvider::class)->alignVatSettings(['client_id' => 'id', 'client_secret' => 'secret']);
    }

    /**
     * Until the identity is verified nothing else answers, so nothing else is
     * asked.
     */
    public function testCheckAccountStopsAtAnUnverifiedIdentity(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token'])),
            static fn (): MockResponse => new MockResponse((string) json_encode(['created_at' => '2026-09-25T09:58:15Z', 'company_verification_status' => 'failed'])),
        ]));

        $status = self::getContainer()->get(SuperPdpProvider::class)->checkAccount(['client_id' => 'id', 'client_secret' => 'secret']);

        self::assertSame(AccountVerification::Failed, $status->verification);
        self::assertNull($status->companyName);
    }

    public function testCheckAccountSaysWhenTheCredentialsAreRefused(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse('', ['http_code' => 401]),
        ]));

        $status = self::getContainer()->get(SuperPdpProvider::class)->checkAccount(['client_id' => 'id', 'client_secret' => 'wrong']);

        self::assertSame(AccountVerification::Failed, $status->verification);
        self::assertTrue($status->answered);
        self::assertSame('einvoicing.provider.super_pdp.bad_credentials', $status->error);
    }

    /**
     * A connected account: the stored access token goes out, and no
     * credentials are asked for.
     */
    public function testSendGoesThroughAConnectedAccount(): void
    {
        $tokens = [];
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient(
            static function (string $method, string $url, array $options) use (&$tokens): MockResponse {
                $tokens[] = $options['normalized_headers']['authorization'][0] ?? null;

                return new MockResponse((string) json_encode(str_contains($url, '/v1.beta/invoices?') ? ['id' => 4242] : ['data' => []]));
            },
        ));

        $result = self::getContainer()->get(SuperPdpProvider::class)->send($this->createEligibleInvoice(), [
            'authorization' => (string) $this->connectedAccount(new DateTimeImmutable('+20 minutes')),
        ]);

        self::assertTrue($result->success);
        self::assertSame('4242', $result->externalReference);
        self::assertSame(['Authorization: Bearer stored-access'], array_values(array_unique($tokens)));
    }

    /**
     * The company withdrew its consent on SUPER PDP: an answer about the
     * account, which stops electronic invoicing until it connects again.
     */
    public function testCheckAccountSaysWhenTheConnectionIsGone(): void
    {
        self::getContainer()->set(SuperPdpApplication::class, new SuperPdpApplication('app-id', 'app-secret'));
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['error' => 'invalid_grant']), ['http_code' => 400]),
        ]));

        $status = self::getContainer()->get(SuperPdpProvider::class)->checkAccount([
            'authorization' => (string) $this->connectedAccount(new DateTimeImmutable('-1 hour')),
        ]);

        self::assertSame(AccountVerification::Failed, $status->verification);
        self::assertTrue($status->answered);
        self::assertSame('einvoicing.provider.super_pdp.disconnected', $status->error);
    }

    public function testResolveProcessingStatusReturnsRejectedWhenTheInitialSendFailed(): void
    {
        $submission = new ElectronicInvoiceSubmission()->setSuccess(false);

        $status = self::getContainer()->get(SuperPdpProvider::class)->resolveProcessingStatus($submission);

        self::assertSame(ElectronicInvoiceProcessingStatus::Rejected, $status);
    }

    public function testResolveProcessingStatusReturnsPendingWhenNotYetPolled(): void
    {
        $submission = new ElectronicInvoiceSubmission()->setSuccess(true);

        $status = self::getContainer()->get(SuperPdpProvider::class)->resolveProcessingStatus($submission);

        self::assertSame(ElectronicInvoiceProcessingStatus::Pending, $status);
    }

    /**
     * @return iterable<string, array{string, ElectronicInvoiceProcessingStatus}>
     */
    public static function statusCodeProvider(): iterable
    {
        yield 'fr:205 Accepted' => ['fr:205', ElectronicInvoiceProcessingStatus::Accepted];
        yield 'fr:206 Partly accepted' => ['fr:206', ElectronicInvoiceProcessingStatus::Accepted];
        yield 'fr:209 Completed' => ['fr:209', ElectronicInvoiceProcessingStatus::Accepted];
        yield 'fr:212 Payment received' => ['fr:212', ElectronicInvoiceProcessingStatus::Accepted];
        yield 'fr:207 Disputed' => ['fr:207', ElectronicInvoiceProcessingStatus::Disputed];
        yield 'fr:210 Refused' => ['fr:210', ElectronicInvoiceProcessingStatus::Refused];
        yield 'fr:213 Rejected' => ['fr:213', ElectronicInvoiceProcessingStatus::Rejected];
        yield 'fr:501 Inadmissible' => ['fr:501', ElectronicInvoiceProcessingStatus::Rejected];
        yield 'api:rejected' => ['api:rejected', ElectronicInvoiceProcessingStatus::Rejected];
        yield 'api:invalid' => ['api:invalid', ElectronicInvoiceProcessingStatus::Rejected];
        yield 'fr:201 Sent (non-terminal)' => ['fr:201', ElectronicInvoiceProcessingStatus::Pending];
        yield 'fr:208 On hold: the company has something to provide' => ['fr:208', ElectronicInvoiceProcessingStatus::Suspended];
    }

    #[DataProvider('statusCodeProvider')]
    public function testResolveProcessingStatusClassifiesKnownStatusCodes(string $statusCode, ElectronicInvoiceProcessingStatus $expected): void
    {
        $submission = new ElectronicInvoiceSubmission()->setSuccess(true)->setStatusCode($statusCode);

        $status = self::getContainer()->get(SuperPdpProvider::class)->resolveProcessingStatus($submission);

        self::assertSame($expected, $status);
    }

    public function testFetchIncomingMapsListedInvoicesToReceivedData(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token', 'expires_in' => 3600])),
            static fn (): MockResponse => new MockResponse((string) json_encode([
                'count' => 1,
                'has_after' => false,
                'has_before' => false,
                'data' => [
                    [
                        'id' => 555,
                        'company_id' => 1,
                        'created_at' => '2026-01-01T10:00:00Z',
                        'direction' => 'in',
                        'events' => [
                            ['status_code' => 'fr:200', 'created_at' => '2026-01-01T10:00:00Z'],
                            ['status_code' => 'fr:205', 'created_at' => '2026-01-02T10:00:00Z'],
                        ],
                        'en_invoice' => [
                            'number' => 'SUP-0042',
                            'issue_date' => '2026-01-01',
                            'currency_code' => 'EUR',
                            'seller' => [
                                'name' => 'Acme Supplies',
                                'identifiers' => [
                                    ['scheme' => '0002', 'value' => '11122233300045'],
                                ],
                            ],
                            'totals' => [
                                'amount_due_for_payment' => '199.90',
                            ],
                        ],
                    ],
                ],
            ])),
        ]));

        $results = self::getContainer()->get(SuperPdpProvider::class)->fetchIncoming(
            ['client_id' => 'id', 'client_secret' => 'secret'],
            null,
        );

        self::assertCount(1, $results);
        $data = $results[0];
        self::assertSame('555', $data->externalReference);
        self::assertSame('SUP-0042', $data->invoiceNumber);
        self::assertSame('Acme Supplies', $data->sellerName);
        self::assertSame('11122233300045', $data->sellerIdentifier);
        self::assertSame('2026-01-01', $data->issueDate?->format('Y-m-d'));
        self::assertNotNull($data->totalAmount);
        self::assertSame('19990', (string) $data->totalAmount);
        self::assertSame('EUR', $data->currencyCode);
        self::assertSame('fr:205', $data->statusCode);
        // Nothing said about VAT: nothing guessed.
        self::assertNull($data->taxAmount);
        self::assertNull($data->supplyType);
        self::assertFalse($data->supplierVatOnDebits);
    }

    /**
     * The VAT details, as SUPER PDP reported them for the invoice Tricatel
     * sent under its option for debits, in the sandbox on 25/09/2026: the tax
     * in the totals, the framework code, and BT-8 as "3" for the "5" sent.
     */
    public function testFetchIncomingKeepsTheVatDetails(): void
    {
        $listing = (string) json_encode([
            'data' => [
                $this->receivedInvoice(746879, 'S1', '3'),
                $this->receivedInvoice(746878, 'B1', null),
                $this->receivedInvoice(746880, 'M1', null),
            ],
        ]);

        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token'])),
            static fn (): MockResponse => new MockResponse($listing),
        ]));

        $results = self::getContainer()->get(SuperPdpProvider::class)->fetchIncoming(['client_id' => 'id', 'client_secret' => 'secret'], null);

        self::assertSame('10000', (string) $results[0]->taxAmount);
        self::assertSame(380, $results[0]->documentTypeCode);
        self::assertSame(SupplyType::Services, $results[0]->supplyType);
        self::assertTrue($results[0]->supplierVatOnDebits);

        self::assertSame(SupplyType::Goods, $results[1]->supplyType);
        self::assertFalse($results[1]->supplierVatOnDebits);

        // Mixed: no single answer.
        self::assertNull($results[2]->supplyType);
    }

    /**
     * A credit note names the invoice it corrects (BG-3, BT-25): kept, as it
     * is what ties it to the purchase it takes back.
     */
    public function testFetchIncomingKeepsTheInvoiceACreditNoteCorrects(): void
    {
        $creditNote = $this->receivedInvoice(2550119, 'S1', null);
        $creditNote['en_invoice']['type_code'] = 381;
        $creditNote['en_invoice']['preceding_invoice_references'] = [['reference' => 'FACT-10-2026', 'issue_date' => '2026-12-01']];

        $listing = (string) json_encode(['data' => [$creditNote, $this->receivedInvoice(2550120, 'S1', null)]]);

        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token'])),
            static fn (): MockResponse => new MockResponse($listing),
        ]));

        $results = self::getContainer()->get(SuperPdpProvider::class)->fetchIncoming(['client_id' => 'id', 'client_secret' => 'secret'], null);

        self::assertSame(381, $results[0]->documentTypeCode);
        self::assertSame('FACT-10-2026', $results[0]->precedingInvoiceNumber);
        self::assertNull($results[1]->precedingInvoiceNumber);
    }

    public function testRespondSendsTheAnswerAsALifecycleStatus(): void
    {
        $requests = [];
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['body'] ?? null];

            return str_ends_with($url, '/oauth2/token')
                ? new MockResponse((string) json_encode(['access_token' => 'a-token']))
                : new MockResponse((string) json_encode(['id' => 1, 'status_code' => 'fr:210']));
        }));

        self::getContainer()->get(SuperPdpProvider::class)->respond(
            ['client_id' => 'id', 'client_secret' => 'secret'],
            '746879',
            ReceiptResponse::Refused,
            ResponseReason::VatRate,
            'Taux de 5,5 % attendu',
        );

        [$method, $url, $body] = $requests[1];
        self::assertSame('POST', $method);
        self::assertStringEndsWith('/v1.beta/invoice_events', $url);
        self::assertSame([
            'invoice_id' => 746879,
            'status_code' => 'fr:210',
            'details' => [['reason' => 'TX_TVA_ERR', 'notes' => [['contents' => [['content' => 'Taux de 5,5 % attendu']]]]]],
        ], json_decode((string) $body, true));
    }

    /**
     * @return array<string, mixed>
     */
    private function receivedInvoice(int $id, string $framework, ?string $vatPointDateCode): array
    {
        $enInvoice = [
            'number' => 'TRI-' . $id,
            'issue_date' => '2026-09-25',
            'type_code' => 380,
            'currency_code' => 'EUR',
            'process_control' => ['business_process_type' => $framework, 'specification_identifier' => 'urn:cen.eu:en16931:2017'],
            'seller' => ['name' => 'Tricatel'],
            'totals' => [
                'total_without_vat' => '500.00',
                'total_vat_amount' => ['value' => '100.00', 'currency_code' => 'EUR'],
                'total_with_vat' => '600.00',
                'amount_due_for_payment' => '600.00',
            ],
        ];

        if (null !== $vatPointDateCode) {
            $enInvoice['vat_point_date_code'] = $vatPointDateCode;
        }

        return ['id' => $id, 'direction' => 'in', 'events' => [], 'en_invoice' => $enInvoice];
    }

    public function testFetchIncomingReturnsEmptyWhenCredentialsAreMissing(): void
    {
        $results = self::getContainer()->get(SuperPdpProvider::class)->fetchIncoming([], null);

        self::assertSame([], $results);
    }

    /**
     * Regression test for a real SUPER PDP response observed in production
     * testing: two events created microseconds apart can carry timestamp
     * strings with a *different number of fractional-second digits* (here
     * ".43454Z" vs ".434541Z") — comparing those as plain strings sorts the
     * shorter one after the longer one regardless of which actually happened
     * first, so latestStatusCode() must order by `id` instead.
     */
    public function testLatestStatusCodeOrdersByIdNotByAmbiguousTimestampStrings(): void
    {
        $events = [
            ['id' => 1290543, 'status_code' => 'api:uploaded', 'created_at' => '2026-09-04T10:00:39.834002Z'],
            ['id' => 1290544, 'status_code' => 'fr:200', 'created_at' => '2026-09-04T10:00:40.43454Z'],
            ['id' => 1290545, 'status_code' => 'fr:201', 'created_at' => '2026-09-04T10:00:40.434541Z'],
        ];

        self::assertSame('fr:201', SuperPdpProvider::latestStatusCode($events));
    }

    /**
     * The buyer's "payment sent" (fr:211) reached the seller after the
     * payment was received (fr:212): the invoice stays paid.
     */
    public function testAPaymentSentAfterThePaymentWasReceivedLeavesItPaid(): void
    {
        $events = [
            ['id' => 1, 'status_code' => 'fr:203'],
            ['id' => 2, 'status_code' => 'fr:212'],
            ['id' => 3, 'status_code' => 'fr:211'],
        ];

        self::assertSame('fr:212', SuperPdpProvider::latestStatusCode($events));
    }

    public function testLatestStatusCodeReturnsNullForEmptyOrInvalidInput(): void
    {
        self::assertNull(SuperPdpProvider::latestStatusCode(null));
        self::assertNull(SuperPdpProvider::latestStatusCode([]));
        self::assertNull(SuperPdpProvider::latestStatusCode('not an array'));
    }

    public function testDownloadIncomingDocumentReturnsTheRawContentAndMimeType(): void
    {
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([
            static fn (): MockResponse => new MockResponse((string) json_encode(['access_token' => 'a-token', 'expires_in' => 3600])),
            static fn (): MockResponse => new MockResponse('%PDF-1.7 fake content', ['response_headers' => ['content-type' => 'application/pdf']]),
        ]));

        $document = self::getContainer()->get(SuperPdpProvider::class)->downloadIncomingDocument(
            ['client_id' => 'id', 'client_secret' => 'secret'],
            '555',
        );

        self::assertSame('%PDF-1.7 fake content', $document->content);
        self::assertSame('application/pdf', $document->mimeType);
        self::assertSame('pdf', $document->fileExtension);
    }

    private function connectedAccount(DateTimeImmutable $expiresAt): Ulid
    {
        $cipher = self::getContainer()->get(TokenCipher::class);
        $authorization = new SuperPdpAuthorization($cipher->encrypt('stored-refresh'), $cipher->encrypt('stored-access'), $expiresAt, new DateTimeImmutable());
        $authorization->setCompany($this->company);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($authorization);
        $entityManager->flush();

        $id = $authorization->getId();
        self::assertInstanceOf(Ulid::class, $id);

        return $id;
    }

    private function createEligibleInvoice(): Invoice
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);

        TaxIdentifierFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'label' => 'SIRET',
            'value' => '22222222200022',
        ]);

        $invoice = new Invoice();
        $invoice->setCompany($this->company);
        $invoice->setClient($client);
        $invoice->setInvoiceId('INV-0001');
        $invoice->setStatus(InvoiceStatus::Draft);

        $line = new Line();
        $line->setDescription('Consulting services');
        $line->setPrice(10000);
        $line->setQty(1);
        $line->updateTotal();

        $lineTax = new LineTax();
        $lineTax->setNameSnapshot('VAT');
        $lineTax->setRateSnapshot('20.0000');
        $line->addTax($lineTax);

        $invoice->addLine($line);

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($invoice);
        $entityManager->flush();

        return $invoice;
    }
}
