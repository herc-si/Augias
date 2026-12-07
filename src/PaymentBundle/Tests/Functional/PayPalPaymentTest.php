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

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\PayPal\PayPalCaptureAction;
use Augias\PaymentBundle\PayPal\PayPalClient;
use Augias\PaymentBundle\PayPal\PayPalGatewayFactory;
use Augias\PaymentBundle\PayPal\PayPalPaymentRefresher;
use Augias\PaymentBundle\Repository\PaymentRepository;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Brick\Math\BigInteger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Browser\Test\HasBrowser;
use function array_shift;
use function str_ends_with;

/**
 * The client pays their invoice with PayPal from its link. Through the real
 * Payum gateway, only PayPal's answers are made up.
 */
#[Group('functional')]
final class PayPalPaymentTest extends WebTestCase
{
    use DoctrineTestTrait;
    use HasBrowser;

    public function testTheClientPaysWithPayPal(): void
    {
        $uuid = $this->pay('COMPLETED');

        self::assertSame(PaymentStatus::Captured, $this->thePayment()->getStatus());
        self::assertSame(InvoiceStatus::Paid, $this->invoice($uuid)->getStatus());
    }

    public function testAPaymentOnHoldPaysTheInvoiceOnceReleased(): void
    {
        $company = $this->company;
        $uuid = $this->pay('PENDING');

        self::assertSame(PaymentStatus::Pending, $this->thePayment()->getStatus());
        self::assertSame(InvoiceStatus::Pending, $this->invoice($uuid)->getStatus());

        // As from cron: whichever company is selected is not the payment's.
        $other = CompanyFactory::createOne(['name' => 'Other']);
        $selector = self::getContainer()->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);
        $selector->switchCompany($other->getId());

        self::assertSame(0, $this->refresh(new JsonMockResponse(['id' => 'CAPTURE1', 'status' => 'PENDING'])));
        self::assertSame(1, $this->refresh(new JsonMockResponse(['id' => 'CAPTURE1', 'status' => 'COMPLETED'])));
        self::assertEquals($other->getId(), $selector->getCompany());
        // Settled: not asked about again.
        self::assertSame(0, $this->refresh());

        $selector->switchCompany($company->getId());
        self::assertSame(PaymentStatus::Captured, $this->thePayment()->getStatus());
        self::assertSame(InvoiceStatus::Paid, $this->invoice($uuid)->getStatus());
    }

    public function testAPaymentOnHoldThenRefusedLeavesTheInvoiceDue(): void
    {
        $uuid = $this->pay('PENDING');

        self::assertSame(1, $this->refresh(new JsonMockResponse(['id' => 'CAPTURE1', 'status' => 'DECLINED'])));

        self::assertSame(PaymentStatus::Failed, $this->thePayment()->getStatus());
        self::assertSame(InvoiceStatus::Pending, $this->invoice($uuid)->getStatus());
    }

    private function pay(string $capture): string
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'total' => BigInteger::of(12000),
            'balance' => BigInteger::of(12000),
        ]);
        $method = PaymentMethodFactory::createOne([
            'company' => $this->company,
            'name' => 'PayPal',
            'gatewayName' => 'paypal',
            'factoryName' => PayPalGatewayFactory::NAME,
            'config' => ['client_id' => 'id', 'client_secret' => 'secret', 'sandbox' => true],
            'enabled' => true,
            'internal' => false,
        ]);
        $uuid = (string) $invoice->getUuid();

        $browser = $this->browser()->disableReboot()->client();
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->followRedirects(false);

        $container = self::getContainer();
        $container->set(PayPalCaptureAction::class, new PayPalCaptureAction(
            $this->paypal(
                new JsonMockResponse(['id' => 'ORDER1', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1']]]),
                new JsonMockResponse(['id' => 'ORDER1', 'status' => 'APPROVED']),
                new JsonMockResponse(['id' => 'ORDER1', 'status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'CAPTURE1', 'status' => $capture]]]]]]),
            ),
            $container->get(EntityManagerInterface::class),
            $container->get(TranslatorInterface::class),
            new NullLogger(),
        ));

        $crawler = $browser->request('GET', '/payments/create/' . $uuid);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('button.btn-pay')->form();
        $form['payment[payment_method]'] = (string) $method->getId();
        $form['payment[amount]'] = '120';
        $browser->submit($form);

        $address = (string) $browser->getResponse()->headers->get('Location');
        $browser->request('GET', $address);
        self::assertResponseRedirects('https://www.sandbox.paypal.com/checkoutnow?token=ORDER1');

        // PayPal adds its own parameters to the address it sends back to.
        $browser->request('GET', $address . '?token=ORDER1&PayerID=PAYER1');
        self::assertResponseRedirects();
        $browser->followRedirect();
        self::assertResponseRedirects();

        return $uuid;
    }

    private function refresh(JsonMockResponse ...$responses): int
    {
        $container = self::getContainer();

        return new PayPalPaymentRefresher(
            $container->get(PaymentRepository::class),
            $this->paypal(...$responses),
            $container->get(CompanySelector::class),
            $container->get(EntityManagerInterface::class),
            $container->get(EventDispatcherInterface::class),
            new NullLogger(),
        )->refresh();
    }

    private function paypal(JsonMockResponse ...$responses): PayPalClient
    {
        return new PayPalClient(new MockHttpClient(static function (string $method, string $url) use (&$responses): JsonMockResponse {
            if (str_ends_with($url, '/v1/oauth2/token')) {
                return new JsonMockResponse(['access_token' => 'token']);
            }

            return array_shift($responses) ?? self::fail('Unexpected call to PayPal: ' . $url);
        }));
    }

    private function thePayment(): Payment
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $payment = $em->getRepository(Payment::class)->findOneBy([]);
        self::assertInstanceOf(Payment::class, $payment);

        return $payment;
    }

    private function invoice(string $uuid): Invoice
    {
        $invoice = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Invoice::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Invoice::class, $invoice);

        return $invoice;
    }
}
