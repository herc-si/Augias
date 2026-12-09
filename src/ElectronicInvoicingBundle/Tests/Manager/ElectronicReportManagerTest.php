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

namespace Augias\ElectronicInvoicingBundle\Tests\Manager;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\BillBundle\Manager\BillManager;
use Augias\BillBundle\Manager\BillPaymentManager;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmissionEvent;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicReport;
use Augias\ElectronicInvoicingBundle\Enum\ElectronicInvoicingProblem;
use Augias\ElectronicInvoicingBundle\Enum\ReceiptResponse;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoicingAlerts;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicReportManager;
use Augias\ElectronicInvoicingBundle\Manager\ForeignPurchaseBuilder;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Augias\ElectronicInvoicingBundle\Manager\ReportDataBuilder;
use Augias\ElectronicInvoicingBundle\Notification\ElectronicInvoicingProblemNotification;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicInvoiceProviderRegistry;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpClient;
use Augias\ElectronicInvoicingBundle\Reform\SalesReporting;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicInvoiceProviderSettingRepository;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicReportRepository;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteLine;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\NotificationBundle\Notification\NotificationManager;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery as M;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use function json_decode;
use function json_encode;
use function str_contains;

#[CoversClass(ElectronicReportManager::class)]
final class ElectronicReportManagerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;
    use MockeryPHPUnitIntegration;

    private int $transactionsPosted = 0;

    private bool $platformUp = true;

    /** @var list<string> what the directory lists for the buyer's SIREN */
    private array $directory = ['0225:123456789'];

    /** @var array<string, mixed>|null */
    private ?array $lastEvent = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');
        // On since before the platform was connected, which then sets the start.
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::EREPORTING_SINCE_CONFIG_PATH, '2020-01-01');

        self::getContainer()->set(SuperPdpClient::class, new SuperPdpClient(new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            if (str_contains($url, '/oauth2/token')) {
                return new MockResponse((string) json_encode(['access_token' => 'a-token']));
            }

            if (! $this->platformUp) {
                return new MockResponse('', ['http_code' => 503]);
            }

            if (str_contains($url, '/french_directory/')) {
                return new MockResponse((string) json_encode(['data' => array_map(static fn (string $id): array => ['identifier' => $id], $this->directory)]));
            }

            if (str_contains($url, '/invoice_events')) {
                $this->lastEvent = json_decode((string) $options['body'], true);

                return new MockResponse((string) json_encode(['id' => 2634088, 'status_code' => 'fr:212']));
            }

            ++$this->transactionsPosted;

            return new MockResponse((string) json_encode(['data' => [['id' => 41]]]));
        })));

        $setting = new ElectronicInvoiceProviderSetting();
        $setting->setCompany($this->company)->setName('SUPER PDP')->setProvider('super_pdp')
            ->setSettings(['client_id' => 'id', 'client_secret' => 'secret'])->setActive(true);
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($setting);
        $entityManager->flush();
    }

    public function testASaleToAPrivateIndividualIsReportedOnce(): void
    {
        $this->invoice(private: true, date: 'today');

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company), 'Not twice.');
        self::assertSame(1, $this->transactionsPosted);
    }

    /**
     * Credited before the hourly run, the sale still happened: it is reported,
     * and the credit note that took it back is reported on its own.
     */
    public function testACreditedSaleIsStillReported(): void
    {
        $invoice = $this->invoice(private: true, date: 'today');
        $invoice->setStatus(InvoiceStatus::Credited);
        self::getContainer()->get('doctrine')->getManager()->flush();

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
    }

    /**
     * A business is invoiced electronically, and a sale from before
     * reporting started is not the platform's to receive.
     */
    public function testOnlyPrivateSalesFromTheStartOnAreReported(): void
    {
        $this->invoice(private: false, date: 'today');
        $this->invoice(private: true, date: '2020-01-01');

        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company));
    }

    /**
     * Connected to receive invoices, not to declare its sales: nothing is
     * reported until the company asks for it.
     */
    public function testNoPrivateSaleIsReportedWithReportingOff(): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::EREPORTING_SINCE_CONFIG_PATH, null);
        $this->paid($this->invoice(private: true, date: 'today'));

        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame(0, $this->transactionsPosted);
    }

    /**
     * Switched on months after the platform was connected, what was sold in
     * between is not declared all at once.
     */
    public function testSalesFromBeforeReportingWasSwitchedOnAreNotCaughtUp(): void
    {
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $setting = $entityManager->getRepository(ElectronicInvoiceProviderSetting::class)->findOneBy([]);
        self::assertInstanceOf(ElectronicInvoiceProviderSetting::class, $setting);
        $setting->setCreated(new DateTimeImmutable('-3 months'));
        $entityManager->flush();
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::EREPORTING_SINCE_CONFIG_PATH, new DateTimeImmutable('today')->format('Y-m-d'));

        $this->invoice(private: true, date: 'yesterday');
        $this->invoice(private: true, date: 'today');

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
    }

    /** The payment status of an e-invoice is no e-reporting: the switch leaves it alone. */
    public function testAnInvoiceSentElectronicallyIsMarkedPaidWithReportingOff(): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::EREPORTING_SINCE_CONFIG_PATH, null);
        $invoice = $this->invoice(private: false, date: 'today');
        $this->sentElectronically($invoice);
        $this->paid($invoice);

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame('fr:212', $this->lastStatusCode());
    }

    public function testAFailedReportIsTriedAgain(): void
    {
        $this->invoice(private: true, date: 'today');

        $this->platformUp = false;
        self::assertSame(['reported' => 0, 'failed' => 1], $this->manager()->reportPending($this->company));

        $this->platformUp = true;
        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));

        $reports = self::getContainer()->get('doctrine')->getRepository(ElectronicReport::class)->findAll();
        self::assertCount(1, $reports);
        self::assertTrue($reports[0]->isSuccess());
        self::assertSame('41', $reports[0]->getExternalReference());
    }

    /**
     * For services whose VAT falls due on payment, the money received on an
     * invoice sent electronically goes back on that invoice, as fr:212 with
     * the amount by rate — once per payment.
     */
    /**
     * Tried again every hour, a failure is told once — not every hour.
     */
    public function testAFailedReportIsToldOnce(): void
    {
        $this->invoice(private: true, date: 'today');
        $this->platformUp = false;

        $notifications = M::mock(NotificationManager::class);
        $notifications->shouldReceive('sendNotification')
            ->once()
            ->with(M::on(fn (mixed $notification): bool => $notification instanceof ElectronicInvoicingProblemNotification
                && ElectronicInvoicingProblem::ReportFailed === $notification->getParameters()['problem']
                && $this->company->getId()->equals($notification->getParameters()['company']->getId())));

        $manager = new ElectronicReportManager(
            self::getContainer()->get(ElectronicInvoiceProviderSettingRepository::class),
            self::getContainer()->get(ElectronicInvoiceProviderRegistry::class),
            self::getContainer()->get(ElectronicReportRepository::class),
            self::getContainer()->get(ReportDataBuilder::class),
            self::getContainer()->get('doctrine.orm.entity_manager'),
            new ElectronicInvoicingAlerts($notifications, new NullLogger()),
            new MockClock(),
            self::getContainer()->get(SalesReporting::class),
            self::getContainer()->get(ForeignSaleBuilder::class),
            self::getContainer()->get(ForeignPurchaseBuilder::class),
        );

        self::assertSame(['reported' => 0, 'failed' => 1], $manager->reportPending($this->company));
        self::assertSame(['reported' => 0, 'failed' => 1], $manager->reportPending($this->company));
    }

    /**
     * A purchase received electronically and accepted, paid: the supplier is
     * told (fr:211, amount "MPA" as the sandbox took it) — once.
     */
    public function testPayingAnAcceptedPurchaseTellsTheSupplier(): void
    {
        $bill = $this->purchase(ReceiptResponse::Accepted->value);
        self::getContainer()->get(BillPaymentManager::class)->recordPayment($bill, BigInteger::of(12000), new DateTimeImmutable('today'), BillPaymentMethod::BankTransfer);

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company), 'Not twice.');

        self::assertSame(747283, $this->lastEvent['invoice_id'] ?? null);
        self::assertSame('fr:211', $this->lastEvent['status_code'] ?? null);
        self::assertSame([[
            'type_code' => 'MPA',
            'amount' => '120.00',
            'currency_code' => 'EUR',
            'date' => new DateTimeImmutable('today')->format('Y-m-d'),
        ]], $this->lastEvent['details'][0]['reported_data'] ?? null);
    }

    /**
     * Paid without being answered first, as on app-test on 01/12/2026: paying
     * it accepts it, so the supplier is told all the same. Imported with the
     * platform's own status (fr:203), or none.
     */
    #[DataProvider('neverAnswered')]
    public function testPayingAPurchaseNeverAnsweredTellsTheSupplier(?string $importedStatus): void
    {
        $bill = $this->purchase($importedStatus);
        self::getContainer()->get(BillPaymentManager::class)->recordPayment($bill, BigInteger::of(12000), new DateTimeImmutable('today'), BillPaymentMethod::BankTransfer);

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame('fr:211', $this->lastEvent['status_code'] ?? null);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function neverAnswered(): iterable
    {
        yield 'no status' => [null];
        yield 'made available' => ['fr:203'];
    }

    /**
     * Disputed or refused, the invoice is not settled: its payment is not
     * passed on.
     */
    #[DataProvider('unsettled')]
    public function testPayingAPurchaseDisputedOrRefusedTellsNoOne(ReceiptResponse $answered): void
    {
        $bill = $this->purchase($answered->value);
        self::getContainer()->get(BillPaymentManager::class)->recordPayment($bill, BigInteger::of(12000), new DateTimeImmutable('today'), BillPaymentMethod::BankTransfer);

        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertNull($this->lastEvent);
    }

    /**
     * @return iterable<string, array{ReceiptResponse}>
     */
    public static function unsettled(): iterable
    {
        yield 'disputed' => [ReceiptResponse::Disputed];
        yield 'refused' => [ReceiptResponse::Refused];
    }

    public function testAPaymentOnAnInvoiceSentElectronicallyMarksItPaid(): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '0');

        $invoice = $this->invoice(private: false, date: 'today');
        $this->sentElectronically($invoice);

        $payment = new Payment();
        $payment->setCompany($this->company);
        $payment->setTotalAmount(600);
        $payment->setCurrencyCode('EUR');
        $payment->setStatus(PaymentStatus::Captured);
        $payment->setCompleted(new DateTimeImmutable('today'));
        $invoice->addPayment($payment);

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($payment);
        $entityManager->flush();
        $entityManager->refresh($invoice);

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company), 'Not twice.');

        self::assertSame(748473, $this->lastEvent['invoice_id'] ?? null);
        self::assertSame('fr:212', $this->lastEvent['status_code'] ?? null);
        self::assertSame([[
            'type_code' => 'MEN',
            'amount' => '6.00',
            'currency_code' => 'EUR',
            'date' => new DateTimeImmutable('today')->format('Y-m-d'),
            'value_percent' => '0.00',
        ]], $this->lastEvent['details'][0]['reported_data'] ?? null);

        // Paid on the invoice at once, under the platform's id for the event,
        // rather than "pending" until the next hourly read of the platform.
        $submission = $invoice->getElectronicInvoiceSubmissions()->first();
        self::assertInstanceOf(ElectronicInvoiceSubmission::class, $submission);
        self::assertSame('fr:212', $submission->getStatusCode());
        self::assertContains('2634088', $submission->getEvents()->map(static fn (ElectronicInvoiceSubmissionEvent $event): string => $event->getProviderEventId())->toArray());
    }

    /**
     * A buyer the directory does not list cannot be told: SUPER PDP answered
     * « L'adresse électronique (MDT-73) est invalide », and the alert came
     * by e-mail (Rémi, 27/11/2026). The invoice page says so instead.
     */
    public function testABuyerNotInTheDirectoryIsNotToldItsInvoiceWasPaid(): void
    {
        $this->directory = [];
        $invoice = $this->invoice(private: false, date: 'today');
        $this->sentElectronically($invoice);
        $this->paid($invoice);

        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertNull($this->lastEvent);
        self::assertEmailCount(0);

        // Registered since: told at the next hour.
        $this->directory = ['0225:123456789'];
        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame('fr:212', $this->lastStatusCode());
    }

    /**
     * Under the VAT franchise no VAT falls due, so nothing goes to the tax
     * administration; the invoice sent on the platform is still told it was
     * paid (fr:212), the whole amount at no rate, which closes its lifecycle
     * (decided by Rémi, 19/11/2026).
     */
    public function testAnInvoiceSentInFranchiseIsToldItWasPaid(): void
    {
        $invoice = $this->invoice(private: false, date: 'today');
        $this->sentElectronically($invoice);

        $payment = new Payment();
        $payment->setCompany($this->company);
        $payment->setTotalAmount(1200);
        $payment->setCurrencyCode('EUR');
        $payment->setStatus(PaymentStatus::Captured);
        $payment->setCompleted(new DateTimeImmutable('today'));
        $invoice->addPayment($payment);

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($payment);
        $entityManager->flush();
        $entityManager->refresh($invoice);

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company), 'Not twice.');

        self::assertSame('fr:212', $this->lastEvent['status_code'] ?? null);
        self::assertSame([[
            'type_code' => 'MEN',
            'amount' => '12.00',
            'currency_code' => 'EUR',
            'date' => new DateTimeImmutable('today')->format('Y-m-d'),
            'value_percent' => '0.00',
        ]], $this->lastEvent['details'][0]['reported_data'] ?? null);
    }

    /**
     * An issued credit note is reported once, like the sale it takes back;
     * a draft has been handed to no one.
     */
    public function testAnIssuedCreditNoteToAPrivateIndividualIsReportedOnce(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'isCompany' => false]);

        foreach ([CreditNoteStatus::Issued, CreditNoteStatus::Draft] as $status) {
            $creditNote = new CreditNote();
            $creditNote->setCompany($this->company);
            $creditNote->setClient($client);
            $creditNote->setCreditNoteId('AV-' . $status->value);
            $creditNote->setStatus($status);
            $creditNote->setCreditNoteDate(new DateTimeImmutable('today'));
            $creditNote->addLine(new CreditNoteLine()->setDescription('Pizza')->setPrice(1200)->setQty(1)->updateTotal());

            self::getContainer()->get('doctrine')->getManager()->persist($creditNote);
        }

        self::getContainer()->get('doctrine')->getManager()->flush();

        self::assertSame(['reported' => 1, 'failed' => 0], $this->manager()->reportPending($this->company));
        self::assertSame(['reported' => 0, 'failed' => 0], $this->manager()->reportPending($this->company), 'Not twice.');
        self::assertSame(1, $this->transactionsPosted);
    }

    private function lastStatusCode(): mixed
    {
        return $this->lastEvent['status_code'] ?? null;
    }

    private function paid(Invoice $invoice): void
    {
        $payment = new Payment();
        $payment->setCompany($this->company);
        $payment->setTotalAmount(1200);
        $payment->setCurrencyCode('EUR');
        $payment->setStatus(PaymentStatus::Captured);
        $payment->setCompleted(new DateTimeImmutable('today'));
        $invoice->addPayment($payment);

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($payment);
        $entityManager->flush();
        $entityManager->refresh($invoice);
    }

    private function sentElectronically(Invoice $invoice): void
    {
        $submission = new ElectronicInvoiceSubmission();
        $submission->setInvoice($invoice)->setProvider('super_pdp')->setSuccess(true)->setExternalReference('748473');

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($submission);
        $entityManager->flush();
    }

    private function invoice(bool $private, string $date): Invoice
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'isCompany' => ! $private]);

        if (! $private) {
            $client->setSiret('12345678900012');
        }

        $invoice = new Invoice();
        $invoice->setCompany($this->company);
        $invoice->setClient($client);
        $invoice->setInvoiceId('B2C-' . $date . ($private ? '-p' : '-b'));
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setInvoiceDate(new DateTimeImmutable($date));
        $invoice->addLine(new Line()->setDescription('Pizza')->setPrice(1200)->setQty(1)->updateTotal());

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($invoice);
        $entityManager->flush();

        return $invoice;
    }

    private function purchase(?string $status): Bill
    {
        $receipt = new ElectronicInvoiceReceipt();
        $receipt->setCompany($this->company)
            ->setProvider('super_pdp')
            ->setExternalReference('747283')
            ->setInvoiceNumber('TRI-SVC-154004')
            ->setSellerName('Tricatel')
            ->setTotalAmount(BigInteger::of(12000))
            ->setCurrencyCode('EUR')
            ->setStatusCode($status);

        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($receipt);
        $entityManager->flush();

        return self::getContainer()->get(BillManager::class)->createFromReceipt($receipt);
    }

    private function manager(): ElectronicReportManager
    {
        return self::getContainer()->get(ElectronicReportManager::class);
    }
}
