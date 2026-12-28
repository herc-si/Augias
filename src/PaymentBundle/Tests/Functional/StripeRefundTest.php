<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\PaymentBundle\Tests\Functional;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\AccountingBundle\Enum\SettlementMethod;
use Augias\AccountingBundle\Regime\Fr\MicroEntrepriseRegime;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Action\CreditNote\RefundByCard;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteLine;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Service\CreditNoteAllocator;
use Augias\InvoiceBundle\Test\Factory\CreditNoteFactory;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Repository\PaymentRepository;
use Augias\PaymentBundle\Stripe\StripeCheckoutClient;
use Augias\PaymentBundle\Stripe\StripeConnector;
use Augias\PaymentBundle\Stripe\StripeFeeReader;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;
use Augias\PaymentBundle\Stripe\StripeRefunder;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Zenstruck\Browser\Test\HasBrowser;
use function array_column;
use function array_shift;
use function implode;

/**
 * An invoice paid by card: what Stripe kept on it, and its credit note paid
 * back on the card from its own page (Rémi, 28/12/2026). Only Stripe's
 * answers are made up.
 */
#[Group('functional')]
#[CoversClass(RefundByCard::class)]
#[CoversClass(StripeRefunder::class)]
#[CoversClass(StripeFeeReader::class)]
final class StripeRefundTest extends WebTestCase
{
    use DoctrineTestTrait;
    use HasBrowser;

    /**
     * @var list<array{method: string, url: string, body: string, headers: string}>
     */
    private array $calls = [];

    private KernelBrowser $client;

    private CreditNote $creditNote;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $browser = $this->browser()->disableReboot()->client();
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $this->client = $browser;
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());
        $this->client->loginUser(UserFactory::createOne(['companies' => [$this->company]]));

        self::getContainer()->get(SystemConfig::class)->set(AccountingSettings::REGIME, MicroEntrepriseRegime::CODE);

        $method = PaymentMethodFactory::createOne([
            'company' => $this->company,
            'gatewayName' => StripeConnector::GATEWAY_NAME,
            'factoryName' => StripeGatewayFactory::NAME,
            'config' => [StripeConnector::CONFIG_ACCOUNT => 'acct_1', StripeConnector::CONFIG_READY => '1'],
            'enabled' => true,
        ]);
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Paid,
            'total' => BigInteger::of(300),
            'balance' => BigInteger::zero(),
        ]);

        $payment = new Payment()->setInvoice($invoice)->setClient($client)->setMethod($method)->setStatus(PaymentStatus::Captured)->setCompleted(CarbonImmutable::now())->setDetails(['stripe_payment_intent' => 'pi_1']);
        $payment->setTotalAmount(300);
        $payment->setCurrencyCode('EUR');
        $payment->setCompany($invoice->getCompany());
        $this->em->persist($payment);
        $this->em->flush();
        $this->payment = $payment;

        $this->creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => CreditNoteStatus::Issued,
            'creditedInvoice' => $invoice,
            'discount' => new Discount(),
            'lines' => [new CreditNoteLine()->setDescription('Rendu')->setPrice(300)->setQty(1)->updateTotal()],
        ]);
        // As a request finds them: read from the database.
        $this->em->clear();
    }

    public function testTheCreditNoteIsPaidBackOnTheCard(): void
    {
        $this->stripe(new JsonMockResponse(['id' => 're_1', 'status' => 'succeeded']));

        $form = $this->refundForm();
        $this->client->submit($form);
        self::assertStringContainsString('The refund was sent to Stripe', $this->client->getCrawler()->html());

        self::assertCount(1, $this->calls);
        self::assertSame('https://api.stripe.com/v1/refunds', $this->calls[0]['url']);
        self::assertSame('payment_intent=pi_1&amount=300', $this->calls[0]['body']);
        self::assertStringContainsString('Stripe-Account: acct_1', $this->calls[0]['headers']);

        $creditNote = $this->reload();
        self::assertSame(CreditNoteStatus::Settled, $creditNote->getStatus());
        self::assertCount(1, $creditNote->getAllocations());

        // In the books, given back the way it was paid.
        $entries = $this->em->getRepository(LedgerEntry::class)->findBy(['source' => LedgerEntrySource::InvoiceRefund]);
        self::assertCount(1, $entries);
        self::assertSame('-300', (string) $entries[0]->getAmount());
        self::assertSame(SettlementMethod::Online, $entries[0]->getSettlementMethod());

        // Clicked twice: nothing more leaves the account.
        $this->client->submit($form);
        self::assertStringContainsString('Nothing was refunded', $this->client->getCrawler()->html());
        self::assertCount(1, $this->calls);
        self::assertCount(1, $this->reload()->getAllocations());
    }

    public function testAPartOfItAndNeverMoreThanWasPaid(): void
    {
        $this->stripe(new JsonMockResponse(['id' => 're_1', 'status' => 'pending']));

        $form = $this->refundForm();
        $form['stripe_refund[amount]'] = '3.01';
        $this->client->submit($form);
        self::assertStringContainsString('more than can go back on the card', $this->client->getCrawler()->html());
        self::assertSame([], $this->bodies());

        $form['stripe_refund[amount]'] = '1.00';
        $this->client->submit($form);
        self::assertSame(['payment_intent=pi_1&amount=100'], $this->bodies());
        self::assertSame(200, self::getContainer()->get(StripeRefunder::class)->refundable($this->reload()));
    }

    public function testARefusedRefundRecordsNothing(): void
    {
        $this->stripe(new JsonMockResponse(['error' => ['message' => 'The provided key does not have the required permissions']], ['http_code' => 403]));

        $this->client->submit($this->refundForm());
        self::assertStringContainsString('Your Stripe key does not allow refunds', $this->client->getCrawler()->html());

        $creditNote = $this->reload();
        self::assertSame(CreditNoteStatus::Issued, $creditNote->getStatus());
        self::assertCount(0, $creditNote->getAllocations());
    }

    public function testAnInvoicePaidAnotherWayIsNotOffered(): void
    {
        $this->em->find(Payment::class, $this->payment->getId())?->setDetails([]);
        $this->em->flush();

        $page = $this->client->request('GET', '/invoices/credit-notes/view/' . $this->creditNote->getId());
        self::assertCount(1, $page->filter('form[action*="/credit-notes/allocate/"]'));
        self::assertCount(0, $page->filter('form[action*="refund-by-card"]'));
    }

    public function testTheFeeIsReadAndShown(): void
    {
        $this->stripe(
            new JsonMockResponse(['error' => ['message' => 'no']], ['http_code' => 403]),
            new JsonMockResponse(['latest_charge' => ['balance_transaction' => ['fee' => 30, 'currency' => 'eur']]]),
        );
        $reader = self::getContainer()->get(StripeFeeReader::class);

        self::assertSame(0, $reader->readMissing(), 'A key that may not read it leaves it unknown.');
        self::assertSame(1, $reader->readMissing());
        self::assertSame(0, $reader->readMissing(), 'Once known, it is not asked for again.');
        self::assertCount(2, $this->calls);

        $this->em->clear();
        $payment = $this->em->find(Payment::class, $this->payment->getId());
        self::assertInstanceOf(Payment::class, $payment);
        self::assertSame(30, $payment->getFee());
        self::assertSame(270, $payment->getNet());

        $card = $this->client->request('GET', '/invoices/view/' . $payment->getInvoice()?->getId())->filter('#invoice-payment-fees')->text();
        self::assertStringContainsString('0.30', $card);
        self::assertStringContainsString('2.70', $card);
        self::assertStringContainsString('2.70', $this->client->request('GET', '/payments')->filter('#payment-fees tfoot')->text(), 'The total of the year.');
    }

    private function refundForm(): Form
    {
        return $this->client->request('GET', '/invoices/credit-notes/view/' . $this->creditNote->getId())->filter('form[action*="refund-by-card"]')->form();
    }

    /**
     * What was sent to Stripe so far.
     *
     * @phpstan-impure
     * @return list<string>
     */
    private function bodies(): array
    {
        return array_column($this->calls, 'body');
    }

    private function reload(): CreditNote
    {
        $this->em->clear();
        $creditNote = $this->em->find(CreditNote::class, $this->creditNote->getId());
        self::assertInstanceOf(CreditNote::class, $creditNote);

        return $creditNote;
    }

    private function stripe(JsonMockResponse ...$responses): void
    {
        $client = new StripeCheckoutClient(new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): JsonMockResponse {
            $this->calls[] = ['method' => $method, 'url' => $url, 'body' => (string) ($options['body'] ?? ''), 'headers' => implode("\n", $options['headers'] ?? [])];

            return array_shift($responses) ?? new JsonMockResponse([], ['http_code' => 500]);
        }), 'rk_test_platform');
        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $container->set(StripeRefunder::class, new StripeRefunder($client, $container->get(CreditNoteAllocator::class), $em, new NullLogger()));
        $container->set(StripeFeeReader::class, new StripeFeeReader($container->get(PaymentRepository::class), $client, $container->get(CompanySelector::class), $em, new NullLogger()));
    }
}
