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
use Augias\PaymentBundle\Action\StripeConnect\Back;
use Augias\PaymentBundle\Action\StripeConnect\Connect;
use Augias\PaymentBundle\Action\StripeConnect\Dashboard;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Repository\PaymentMethodRepository;
use Augias\PaymentBundle\Stripe\StripeCaptureAction;
use Augias\PaymentBundle\Stripe\StripeCheckoutClient;
use Augias\PaymentBundle\Stripe\StripeConnectClient;
use Augias\PaymentBundle\Stripe\StripeConnector;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;
use Augias\PaymentBundle\Test\Factory\PaymentMethodFactory;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Browser\Test\HasBrowser;
use function array_shift;
use function implode;
use function json_decode;

/**
 * A company takes cards without a key to copy: it opens its own Stripe
 * account from Augias (Rémi, 23/12/2026). Only Stripe's answers are made up.
 */
#[Group('functional')]
#[CoversClass(Connect::class)]
#[CoversClass(Back::class)]
#[CoversClass(Dashboard::class)]
#[CoversClass(StripeConnector::class)]
#[CoversClass(StripeConnectClient::class)]
final class StripeConnectTest extends WebTestCase
{
    use DoctrineTestTrait;
    use HasBrowser;

    /**
     * @var list<array{method: string, url: string, headers: array<string, string>, body: string}>
     */
    private array $calls = [];

    public function testACompanyOpensItsStripeAccountAndIsPaidOnIt(): void
    {
        $browser = $this->signedIn();
        $this->stripe(
            new JsonMockResponse(['id' => 'acct_1']),
            new JsonMockResponse(['url' => 'https://connect.stripe.com/setup/1']),
            new JsonMockResponse(['configuration' => ['merchant' => ['capabilities' => ['card_payments' => ['status' => 'restricted']]]]]),
            new JsonMockResponse(['configuration' => ['merchant' => ['capabilities' => ['card_payments' => ['status' => 'active']]]]]),
        );

        $crawler = $browser->request('GET', '/payments/methods?selectedGateway=stripe_checkout');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-stripe-connect="offered"]'));
        self::assertCount(0, $crawler->filter('[name="payment_methods[config][secret_key]"]'));

        $browser->submit($crawler->filter('[data-stripe-connect] form')->form());
        self::assertResponseRedirects('https://connect.stripe.com/setup/1');

        // The company's own account: it pays the fees, Stripe the losses.
        $sent = json_decode($this->calls[0]['body'], true);
        self::assertSame('https://api.stripe.com/v2/core/accounts', $this->calls[0]['url']);
        self::assertSame('Bearer rk_test_platform', $this->calls[0]['headers']['authorization']);
        self::assertSame('express', $sent['dashboard']);
        // Stripe refuses these from a platform based in France (24/12/2026).
        self::assertArrayNotHasKey('contact_email', $sent);
        self::assertArrayNotHasKey('display_name', $sent);
        self::assertSame(['country' => 'fr'], $sent['identity']);
        self::assertSame(['fees_collector' => 'stripe', 'losses_collector' => 'stripe'], $sent['defaults']['responsibilities']);
        $method = $this->method();
        self::assertSame('augias-connect-' . $method->getId(), $this->calls[0]['headers']['idempotency-key']);
        self::assertFalse($method->isEnabled());

        $link = json_decode($this->calls[1]['body'], true);
        self::assertSame('acct_1', $link['account']);
        self::assertStringEndsWith('/payments/stripe/return', $link['use_case']['account_onboarding']['return_url']);
        self::assertStringEndsWith('/payments/stripe/resume', $link['use_case']['account_onboarding']['refresh_url']);

        // Back too early: clients are not offered a page that cannot open.
        $browser->request('GET', '/payments/stripe/return');
        self::assertResponseRedirects('/payments/methods?selectedGateway=stripe_connect');
        self::assertFalse($this->method()->isEnabled());
        $crawler = $browser->followRedirect();
        self::assertCount(1, $crawler->filter('[data-stripe-connect="pending"]'));
        self::assertCount(0, $crawler->filter('[name="payment_methods[enabled]"]'));

        $browser->request('GET', '/payments/stripe/return');
        self::assertTrue($this->method()->isEnabled());
        $crawler = $browser->followRedirect();
        self::assertCount(1, $crawler->filter('[data-stripe-connect="ready"] a[href="/payments/stripe/dashboard"]'));
        self::assertStringNotContainsString('acct_1', $crawler->html());
        self::assertStringNotContainsString('rk_test_platform', $crawler->html());
    }

    public function testAClientPaysOnTheCompanysAccount(): void
    {
        $method = $this->connected(true);
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => InvoiceStatus::Pending,
            'total' => BigInteger::of(12000),
            'balance' => BigInteger::of(12000),
        ]);
        $uuid = $invoice->getUuid();

        $browser = $this->browser()->disableReboot()->client();
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->followRedirects(false);
        $this->stripe(
            new JsonMockResponse(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1']),
            new JsonMockResponse(['id' => 'cs_1', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']),
        );

        $form = $browser->request('GET', '/payments/create/' . $uuid)->filter('button.btn-pay')->form();
        $form['payment[payment_method]'] = (string) $method->getId();
        $form['payment[amount]'] = '120';
        $browser->submit($form);
        $capture = (string) $browser->getResponse()->headers->get('Location');
        $browser->request('GET', $capture);
        self::assertResponseRedirects('https://checkout.stripe.com/c/pay/cs_1');
        $browser->request('GET', $capture);
        $browser->followRedirect();

        self::assertCount(2, $this->calls);
        foreach ($this->calls as $call) {
            self::assertSame('Bearer rk_test_platform', $call['headers']['authorization']);
            self::assertSame('acct_1', $call['headers']['stripe-account']);
        }
        self::assertStringNotContainsString('application_fee', $this->calls[0]['body']);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $paid = $em->getRepository(Invoice::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Invoice::class, $paid);
        self::assertSame(InvoiceStatus::Paid, $paid->getStatus());
    }

    public function testASecondTryComesBackToTheSameAccount(): void
    {
        $this->connected(false);
        $browser = $this->signedIn();
        $this->stripe(new JsonMockResponse(['url' => 'https://connect.stripe.com/setup/2']), new JsonMockResponse(['url' => 'https://connect.stripe.com/setup/3']));

        $crawler = $browser->request('GET', '/payments/methods?selectedGateway=stripe_connect');
        $browser->submit($crawler->filter('[data-stripe-connect] form')->form());
        self::assertResponseRedirects('https://connect.stripe.com/setup/2');

        // Stripe's page had expired: it sends the user back for a new one.
        $browser->request('GET', '/payments/stripe/resume');
        self::assertResponseRedirects('https://connect.stripe.com/setup/3');

        foreach ($this->calls as $call) {
            self::assertSame('https://api.stripe.com/v2/core/account_links', $call['url']);
        }
    }

    public function testTheCompanyOpensItsDashboardAtStripe(): void
    {
        $this->connected(true);
        $browser = $this->signedIn();
        $this->stripe(
            new JsonMockResponse(['url' => 'https://connect.stripe.com/express/1']),
            new JsonMockResponse(['error' => ['message' => 'No such account: acct_1']], ['http_code' => 404]),
        );

        $browser->request('GET', '/payments/stripe/dashboard');
        self::assertResponseRedirects('https://connect.stripe.com/express/1');
        $sent = json_decode($this->calls[0]['body'], true);
        self::assertSame('acct_1', $sent['account']);
        self::assertSame('account_dashboard', $sent['use_case']['type']);
        self::assertStringEndsWith('/payments/stripe/dashboard', $sent['use_case']['account_dashboard']['refresh_url']);

        $browser->request('GET', '/payments/stripe/dashboard');
        self::assertResponseRedirects('/payments/methods?selectedGateway=stripe_connect');
        self::assertStringNotContainsString('acct_1', $browser->followRedirect()->html());
    }

    public function testStripeTurningTheAccountDownLeavesNothingOn(): void
    {
        $browser = $this->signedIn();
        $this->stripe(new JsonMockResponse(['error' => ['message' => 'Accounts v2 is not enabled for acct_platform']], ['http_code' => 400]));

        $crawler = $browser->request('GET', '/payments/methods?selectedGateway=stripe_checkout');
        $browser->submit($crawler->filter('[data-stripe-connect] form')->form());
        self::assertResponseRedirects('/payments/methods');
        self::assertStringNotContainsString('acct_platform', $browser->followRedirect()->html());
        self::assertFalse($this->method()->isEnabled());

        // The method left behind still offers the way in.
        $crawler = $browser->request('GET', '/payments/methods?selectedGateway=stripe_connect');
        self::assertCount(1, $crawler->filter('[data-stripe-connect="offered"]'));
    }

    public function testNothingIsOpenedWithoutTheForm(): void
    {
        $browser = $this->signedIn();
        $this->stripe();

        $browser->request('POST', '/payments/stripe/connect', ['_token' => 'nope']);
        self::assertResponseStatusCodeSame(400);
        $browser->request('GET', '/payments/stripe/resume');
        self::assertResponseRedirects('/payments/methods');
        $browser->request('GET', '/payments/stripe/dashboard');
        self::assertResponseRedirects('/payments/methods');
        self::assertSame([], $this->calls);
    }

    public function testWithoutAPlatformKeyTheCompanyTypesItsOwn(): void
    {
        $browser = $this->signedIn();

        $crawler = $browser->request('GET', '/payments/methods?selectedGateway=stripe_checkout');
        self::assertCount(0, $crawler->filter('[data-stripe-connect]'));
        self::assertCount(1, $crawler->filter('[name="payment_methods[config][secret_key]"]'));

        $browser->request('GET', '/payments/stripe/resume');
        self::assertResponseStatusCodeSame(404);
    }

    private function signedIn(): KernelBrowser
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        $browser = $this->browser()->disableReboot()->actingAs($user)->client();
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->followRedirects(false);

        return $browser;
    }

    private function connected(bool $ready): PaymentMethod
    {
        return PaymentMethodFactory::createOne([
            'company' => $this->company,
            'name' => 'Carte bancaire',
            'gatewayName' => StripeConnector::GATEWAY_NAME,
            'factoryName' => StripeGatewayFactory::NAME,
            'config' => [StripeConnector::CONFIG_ACCOUNT => 'acct_1'] + ($ready ? [StripeConnector::CONFIG_READY => '1'] : []),
            'enabled' => $ready,
            'internal' => false,
        ]);
    }

    private function method(): PaymentMethod
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $method = $em->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => StripeConnector::GATEWAY_NAME]);
        self::assertInstanceOf(PaymentMethod::class, $method);

        return $method;
    }

    private function stripe(JsonMockResponse ...$responses): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): JsonMockResponse {
            $headers = [];
            foreach ($options['normalized_headers'] ?? [] as $name => $lines) {
                $headers[$name] = (string) preg_replace('/^[^:]+: /', '', implode(',', $lines));
            }
            $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => (string) ($options['body'] ?? '')];

            return array_shift($responses) ?? new JsonMockResponse([], ['http_code' => 500]);
        });

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $translator = $container->get(TranslatorInterface::class);
        $container->set(StripeConnector::class, new StripeConnector(
            new StripeConnectClient($http, 'rk_test_platform'),
            $container->get(PaymentMethodRepository::class),
            $em,
            $container->get(RouterInterface::class),
            $translator,
        ));
        $container->set(StripeCaptureAction::class, new StripeCaptureAction(new StripeCheckoutClient($http, 'rk_test_platform'), $em, $translator, new NullLogger()));
    }
}
