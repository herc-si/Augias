<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\PaymentBundle\Tests\Twig\Components;

use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Factory\PaymentFactories;
use Augias\PaymentBundle\Gateway\ConnectionTest;
use Augias\PaymentBundle\PayPal\PayPalClient;
use Augias\PaymentBundle\Repository\PaymentMethodRepository;
use Augias\PaymentBundle\Stripe\StripeCheckoutClient;
use Augias\PaymentBundle\Stripe\StripeConnectClient;
use Augias\PaymentBundle\Stripe\StripeConnector;
use Augias\PaymentBundle\Twig\Components\PaymentSettings;
use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Translation\IdentityTranslator;

final class PaymentSettingsTest extends LiveComponentTest
{
    #[DataProvider('paymentMethodsProvider')]
    public function testRenderPaymentSettings(string $method): void
    {
        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => $method],
            client: $this->client,
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    /**
     * The key as typed, not saved yet, is the one checked; nothing is saved.
     */
    public function testTheConnectionIsTestedWithTheKeyTyped(): void
    {
        $sent = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$sent): JsonMockResponse {
            $sent[] = $options['normalized_headers']['authorization'][0] ?? '';

            return $method === 'GET'
                ? new JsonMockResponse(['data' => []])
                : new JsonMockResponse(['error' => ['code' => 'parameter_missing']], ['http_code' => 400]);
        });
        self::getContainer()->set(ConnectionTest::class, new ConnectionTest(new StripeCheckoutClient($http), new PayPalClient($http)));

        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'stripe_checkout'],
            client: $this->client,
        )->actingAs($this->getUser());

        $html = $component->set('payment_methods', [
            'name' => 'Carte bancaire',
            'config' => ['secret_key' => 'rk_live_typed'],
            'enabled' => true,
        ])->call('testConnection')->render()->toString();

        self::assertSame(['Authorization: Bearer rk_live_typed', 'Authorization: Bearer rk_live_typed'], $sent);
        self::assertStringContainsString('this live key may create payments', $html);
        self::assertNull(self::getContainer()->get('doctrine')->getRepository(PaymentMethod::class)->findOneBy(['name' => 'Carte bancaire']));
    }

    /**
     * The key is never sent back to the page: left empty, the one saved is
     * kept, to test the connection and to save (14/12/2026: « si je fais
     * modifier et tester, ça me demande de remettre la clé »).
     */
    public function testASavedKeyIsKeptWhenItsFieldIsLeftEmpty(): void
    {
        $this->csrfTokenManager->method('isTokenValid')->willReturn(true);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $method = new PaymentMethod();
        $method->setName('Carte')->setGatewayName('carte')->setFactoryName('augias_stripe')->setConfig(['factory' => 'augias_stripe', 'secret_key' => 'rk_live_saved'])->setEnabled(true);
        $method->setCompany($em->getReference(Company::class, $this->company->getId()));
        $em->persist($method);
        $em->flush();

        $sent = [];
        $http = new MockHttpClient(static function (string $verb, string $url, array $options) use (&$sent): JsonMockResponse {
            $sent[] = $options['normalized_headers']['authorization'][0] ?? '';

            return $verb === 'GET'
                ? new JsonMockResponse(['data' => []])
                : new JsonMockResponse(['error' => ['code' => 'parameter_missing']], ['http_code' => 400]);
        });
        self::getContainer()->set(ConnectionTest::class, new ConnectionTest(new StripeCheckoutClient($http), new PayPalClient($http)));

        $component = $this->createLiveComponent(name: PaymentSettings::class, data: ['method' => 'carte'], client: $this->client)->actingAs($this->getUser());
        $html = $component->render()->toString();

        self::assertStringNotContainsString('rk_live_saved', $html);
        self::assertStringContainsString('Saved: leave empty to keep it', $html);

        $component->call('testConnection');
        self::assertSame(['Authorization: Bearer rk_live_saved', 'Authorization: Bearer rk_live_saved'], $sent);
        self::assertStringNotContainsString('rk_live_saved', $component->render()->toString());

        $component->set('payment_methods', ['name' => 'Carte bancaire', 'config' => ['secret_key' => ''], 'enabled' => true])->call('save');

        $em->clear();
        $saved = $em->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => 'carte']);
        self::assertInstanceOf(PaymentMethod::class, $saved);
        self::assertSame('Carte bancaire', $saved->getName());
        self::assertSame('rk_live_saved', $saved->getConfig()['secret_key'] ?? null);
    }

    /**
     * Turned on by hand before Stripe agrees, it would send the clients to a
     * page that cannot open; and the account's id is not the user's to set.
     */
    public function testAnAccountWaitingOnStripeCannotBeTurnedOnByHand(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $method = new PaymentMethod();
        $method->setName('Carte bancaire')->setGatewayName(StripeConnector::GATEWAY_NAME)->setFactoryName('augias_stripe')->setConfig([StripeConnector::CONFIG_ACCOUNT => 'acct_1'])->setEnabled(false);
        $method->setCompany($em->getReference(Company::class, $this->company->getId()));
        $em->persist($method);
        $em->flush();

        $component = $this->createLiveComponent(name: PaymentSettings::class, data: ['method' => StripeConnector::GATEWAY_NAME], client: $this->client)->actingAs($this->getUser());
        self::assertStringContainsString('data-stripe-connect="pending"', $component->render()->toString());
        $component->set('payment_methods', ['name' => 'Carte', 'enabled' => true])->call('save');

        $em->clear();
        $saved = $em->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => StripeConnector::GATEWAY_NAME]);
        self::assertInstanceOf(PaymentMethod::class, $saved);
        self::assertSame('Carte', $saved->getName());
        self::assertFalse($saved->isEnabled());
        self::assertSame('acct_1', StripeConnector::accountOf($saved));
    }

    public function testACompanyMayStillTypeItsOwnStripeKey(): void
    {
        $container = self::getContainer();
        $container->set(StripeConnector::class, new StripeConnector(
            new StripeConnectClient(new MockHttpClient(), 'rk_test_platform'),
            $container->get(PaymentMethodRepository::class),
            $container->get(EntityManagerInterface::class),
            $container->get(RouterInterface::class),
            new IdentityTranslator(),
        ));

        $component = $this->createLiveComponent(name: PaymentSettings::class, data: ['method' => 'stripe_checkout'], client: $this->client)->actingAs($this->getUser());

        self::assertStringNotContainsString('payment_methods[config][secret_key]', $component->render()->toString());
        self::assertStringContainsString('payment_methods[config][secret_key]', $component->call('useOwnStripeKey')->render()->toString());
    }

    public function testSavePaymentSettings(): void
    {
        $this->csrfTokenManager
            ->method('isTokenValid')
            ->willReturn(true);

        /** @var Registry $doctrine */
        $doctrine = self::getContainer()->get('doctrine');

        $paymentMethodRepository = $doctrine->getRepository(PaymentMethod::class);

        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'cash'],
            client: $this->client,
        )->actingAs($this->getUser());

        $paymentMethod = $paymentMethodRepository->findOneBy(['gatewayName' => 'cash']);
        self::assertInstanceOf(PaymentMethod::class, $paymentMethod);

        self::assertSame('Cash', $paymentMethod->getName());
        self::assertTrue($paymentMethod->isEnabled());

        $component->set('payment_methods', [
            'name' => 'Test Cash',
            'config' => [],
            'enabled' => false,
        ])->call('save');

        // Gateway name should NOT change for existing payment methods
        $paymentMethod = $paymentMethodRepository->findOneBy(['gatewayName' => 'cash']);
        self::assertInstanceOf(PaymentMethod::class, $paymentMethod);

        self::assertSame('Test Cash', $paymentMethod->getName());

        self::assertSame('cash', $paymentMethod->getGatewayName()); // Gateway name preserved
        self::assertFalse($paymentMethod->isEnabled());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));

        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'cash'], // Use original gateway name
            client: $this->client,
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    public function testCreateNewPaymentSettings(): void
    {
        /** @var Registry $doctrine */
        $doctrine = self::getContainer()->get('doctrine');

        $paymentMethodRepository = $doctrine->getRepository(PaymentMethod::class);

        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'stripe_checkout'],
            client: $this->client,
        )->actingAs($this->getUser());

        $paymentMethod = $paymentMethodRepository->findOneBy(['gatewayName' => 'stripe_checkout']);

        self::assertNull($paymentMethod);

        $component->set('payment_methods', [
            'name' => 'Stripe Test',
            'config' => [
                'secret_key' => 'sk_test_foo',
            ],
            'enabled' => true,
        ])->call('save');

        $paymentMethod = $paymentMethodRepository->findOneBy(['gatewayName' => 'stripe-test']);
        self::assertInstanceOf(PaymentMethod::class, $paymentMethod);

        self::assertSame('Stripe Test', $paymentMethod->getName());
        self::assertSame('augias_stripe', $paymentMethod->getFactoryName());
        self::assertSame('stripe-test', $paymentMethod->getGatewayName());
        self::assertTrue($paymentMethod->isEnabled());
        self::assertSame([
            'factory' => 'augias_stripe',
            'secret_key' => 'sk_test_foo',
        ], $paymentMethod->getConfig());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));

        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'stripe-test'],
            client: $this->client,
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    /**
     * Refused only once confirmed, and in English (28/12/2026): the page says
     * beforehand that a method already used stays, and how to stop offering it.
     */
    public function testAMethodAlreadyUsedIsNotOfferedForDeletion(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $company = $em->getReference(Company::class, $this->company->getId());
        $method = new PaymentMethod();
        $method->setName('Carte')->setGatewayName('carte')->setFactoryName('offline')->setEnabled(true);
        $method->setCompany($company);
        $em->persist($method);
        $em->flush();

        $render = fn (): string => $this->createLiveComponent(name: PaymentSettings::class, data: ['method' => 'carte'], client: $this->client)->actingAs($this->getUser())->render()->toString();
        self::assertStringContainsString('showDeleteConfirmation', $render());

        $payment = new Payment();
        $payment->setMethod($method)->setStatus(PaymentStatus::Captured);
        $payment->setTotalAmount(300);
        $payment->setCurrencyCode('EUR');
        $payment->setCompany($company);
        $em->persist($payment);
        $em->flush();
        $em->clear();

        $html = $render();
        self::assertStringContainsString('has already been used for a payment', $html);
        self::assertStringNotContainsString('data-live-action-param="showDeleteConfirmation"', $html);
    }

    public function testShowDeleteConfirmation(): void
    {
        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'cash'],
            client: $this->client,
        )->actingAs($this->getUser());

        // Initially showDeleteConfirmation should be false
        $rendered = $component->render()->toString();
        self::assertStringNotContainsString('delete-confirmation-modal', $rendered);

        // Call showDeleteConfirmation action
        $component = $component->call('showDeleteConfirmation');

        // After calling showDeleteConfirmation, the modal should appear
        $rendered = $component->render()->toString();
        self::assertStringContainsString('delete-confirmation-modal', $rendered);
    }

    public function testCancelDelete(): void
    {
        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'cash'],
            client: $this->client,
        )->actingAs($this->getUser());

        // First show the delete confirmation modal
        $component = $component->call('showDeleteConfirmation');

        $rendered = $component->render()->toString();
        self::assertStringContainsString('delete-confirmation-modal', $rendered);

        // Now cancel the delete
        $component = $component->call('cancelDelete');

        // After calling cancelDelete, modal should be hidden
        $rendered = $component->render()->toString();
        self::assertStringNotContainsString('delete-confirmation-modal', $rendered);
    }

    public function testPasswordPreservation(): void
    {
        $this->csrfTokenManager
            ->method('isTokenValid')
            ->willReturn(true);

        /** @var Registry $doctrine */
        $doctrine = self::getContainer()->get('doctrine');
        $paymentMethodRepository = $doctrine->getRepository(PaymentMethod::class);

        // Create a payment method with a secret
        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'stripe_checkout'],
            client: $this->client,
        )->actingAs($this->getUser());

        $component->set('payment_methods', [
            'name' => 'Stripe Test',
            'config' => [
                'secret_key' => 'sk_test_secret123',
            ],
            'enabled' => true,
        ])->call('save');

        $paymentMethod = $paymentMethodRepository->findOneBy(['gatewayName' => 'stripe-test']);
        self::assertInstanceOf(PaymentMethod::class, $paymentMethod);
        self::assertSame('sk_test_secret123', $paymentMethod->getConfig()['secret_key']);

        // Update with a new secret
        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'stripe-test'],
            client: $this->client,
        )->actingAs($this->getUser());

        $component->set('payment_methods', [
            'name' => 'Stripe Updated',
            'config' => [
                'secret_key' => 'sk_test_new456',
            ],
            'enabled' => true,
        ])->call('save');

        $paymentMethod = $paymentMethodRepository->findOneBy(['gatewayName' => 'stripe-test']);
        self::assertInstanceOf(PaymentMethod::class, $paymentMethod);
        self::assertSame('Stripe Updated', $paymentMethod->getName());
        // The secret should be updated to the new value
        self::assertSame('sk_test_new456', $paymentMethod->getConfig()['secret_key']);
    }

    public function testModalClosesAfterSave(): void
    {
        $component = $this->createLiveComponent(
            name: PaymentSettings::class,
            data: ['method' => 'cash'],
            client: $this->client,
        )->actingAs($this->getUser());

        $component->set('payment_methods', [
            'name' => 'Cash Updated',
            'config' => [],
            'enabled' => true,
        ])->call('save');

        // Verify redirect doesn't include selectedGateway parameter
        $rendered = $component->render()->toString();
        self::assertStringContainsString('/payments/methods', $rendered);
        self::assertStringNotContainsString('selectedGateway', $rendered);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function paymentMethodsProvider(): iterable
    {
        self::bootKernel();
        $paymentFactories = self::getContainer()->get(PaymentFactories::class);

        foreach ($paymentFactories->getFactories() as $method => $factory) {
            yield $method => [$method];
        }
    }
}
