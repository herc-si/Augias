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
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Stripe\StripeCaptureAction;
use Augias\PaymentBundle\Stripe\StripeCheckoutClient;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Brick\Math\BigInteger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * The client pays their invoice by card from its link: sent to Stripe, back,
 * and the invoice is paid. Through the real Payum gateway, only Stripe's
 * answers are made up.
 */
#[Group('functional')]
final class StripeCheckoutPaymentTest extends WebTestCase
{
    use DoctrineTestTrait;
    use HasBrowser;

    public function testTheClientPaysByCardThroughStripe(): void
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
            'name' => 'Carte bancaire',
            'gatewayName' => 'stripe_checkout',
            'factoryName' => StripeGatewayFactory::NAME,
            'config' => ['secret_key' => 'sk_test_company'],
            'enabled' => true,
            'internal' => false,
        ]);
        $uuid = $invoice->getUuid();

        $browser = $this->browser()->disableReboot()->client();
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->followRedirects(false);
        $this->stripe(
            new JsonMockResponse(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']),
            new JsonMockResponse(['id' => 'cs_1', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']),
        );

        $crawler = $browser->request('GET', '/payments/create/' . $uuid);
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('button.btn-pay')->form();
        $form['payment[payment_method]'] = (string) $method->getId();
        $form['payment[amount]'] = '120';
        $browser->submit($form);

        // To Payum's capture address, which sends the client to Stripe.
        self::assertResponseRedirects();
        $capture = (string) $browser->getResponse()->headers->get('Location');
        $browser->request('GET', $capture);
        self::assertResponseRedirects('https://checkout.stripe.com/c/pay/cs_1');

        // Back from Stripe, on the same capture address.
        $browser->request('GET', $capture);
        self::assertResponseRedirects();
        $browser->followRedirect();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $payment = $em->getRepository(Payment::class)->findOneBy([]);
        self::assertInstanceOf(Payment::class, $payment);
        self::assertSame(PaymentStatus::Captured, $payment->getStatus());

        $paid = $em->getRepository(Invoice::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Invoice::class, $paid);
        self::assertSame(InvoiceStatus::Paid, $paid->getStatus());
    }

    private function stripe(JsonMockResponse ...$responses): void
    {
        $container = self::getContainer();
        $translator = $container->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        $em = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $container->set(StripeCaptureAction::class, new StripeCaptureAction(
            new StripeCheckoutClient(new MockHttpClient($responses)),
            $em,
            $translator,
            new NullLogger(),
        ));
    }
}
