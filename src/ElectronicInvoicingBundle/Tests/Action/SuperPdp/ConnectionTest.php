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

namespace Augias\ElectronicInvoicingBundle\Tests\Action\SuperPdp;

use const PHP_URL_QUERY;
use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Action\SuperPdp\Callback;
use Augias\ElectronicInvoicingBundle\Action\SuperPdp\Connect;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Enum\AccountVerification;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpApplication;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpClient;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use function json_encode;
use function parse_str;
use function parse_url;
use function str_ends_with;

/**
 * The whole round trip, as the browser makes it: off to SUPER PDP, and back
 * with a code.
 */
#[CoversClass(Connect::class)]
#[CoversClass(Callback::class)]
final class ConnectionTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();

        $this->client = self::createClient();
        $this->client->disableReboot();

        $user = UserFactory::createOne(['companies' => [$this->company], 'email' => 'owner@example.com']);
        self::assertInstanceOf(User::class, $user);
        $this->client->loginUser($user);

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
    }

    public function testTheCompanyConnectsItsAccount(): void
    {
        $this->deploymentHasAnApplication();
        $setting = $this->setting();

        $this->client->request('GET', '/electronic-invoicing/super-pdp/connect/' . $setting->getId());

        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://api.superpdp.tech/oauth2/authorize?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        self::assertSame('owner@example.com', $query['login_hint']);

        $this->client->request('GET', '/electronic-invoicing/super-pdp/callback', ['state' => $query['state'], 'code' => 'the-code']);

        self::assertResponseRedirects('/electronic-invoicing/providers');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'SUPER PDP account connected.');

        $this->entityManager->clear();
        $saved = $this->entityManager->find(ElectronicInvoiceProviderSetting::class, $setting->getId());
        self::assertInstanceOf(ElectronicInvoiceProviderSetting::class, $saved);
        self::assertArrayHasKey('authorization', $saved->getSettings());
        // The first platform set up is the one invoices go to, and SUPER PDP
        // was asked at once whether the company is verified.
        self::assertTrue($saved->isActive());
        self::assertSame(AccountVerification::Verified, $saved->getAccountVerification());

        // Its own address is kept at once, for whoever invoices it.
        $addresses = array_values(array_filter(
            $this->entityManager->getRepository(TaxIdentifier::class)->findBy(['company' => $this->company->getId(), 'client' => null]),
            static fn (TaxIdentifier $identifier): bool => $identifier->getLabel() === 'Adresse électronique',
        ));
        self::assertCount(1, $addresses);
        self::assertSame('315143296_92569', $addresses[0]->getValue());
    }

    public function testDecliningOnSuperPdpChangesNothing(): void
    {
        $this->deploymentHasAnApplication();
        $setting = $this->setting();

        $this->client->request('GET', '/electronic-invoicing/super-pdp/callback', ['error' => 'access_denied', 'state' => 'whatever']);

        self::assertResponseRedirects('/electronic-invoicing/providers');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Connecting to SUPER PDP was cancelled');

        $this->entityManager->clear();
        $saved = $this->entityManager->find(ElectronicInvoiceProviderSetting::class, $setting->getId());
        self::assertInstanceOf(ElectronicInvoiceProviderSetting::class, $saved);
        self::assertSame([], $saved->getSettings());
    }

    /**
     * SUPER PDP refuses a SIREN it does not know before showing its page, and
     * would each time: the user is sent again without it, and sees no error.
     * Refused once more, they read why and are told they can go on.
     */
    public function testARefusedSirenIsLeftOutThenTheReasonIsShown(): void
    {
        $this->deploymentHasAnApplication();
        $setting = $this->setting();
        $this->entityManager->persist(new TaxIdentifier()->setCompany($setting->getCompany())->setLabel('SIREN')->setValue('732829320'));
        $this->entityManager->flush();

        $this->client->request('GET', '/electronic-invoicing/super-pdp/connect/' . $setting->getId());
        $first = $this->authorizationQuery();
        self::assertSame('732829320', $first['superpdp_company_number']);

        $refusal = ['error' => 'invalid_request', 'error_description' => 'No company <b>found</b>.'];
        $this->client->request('GET', '/electronic-invoicing/super-pdp/callback', [...$refusal, 'state' => $first['state']]);
        $second = $this->authorizationQuery();
        self::assertArrayNotHasKey('superpdp_company_number', $second);
        self::assertArrayNotHasKey('superpdp_company_number_scheme', $second);
        self::assertSame('owner@example.com', $second['login_hint']);
        self::assertNotSame($first['state'], $second['state']);

        $this->client->request('GET', '/electronic-invoicing/super-pdp/callback', [...$refusal, 'state' => $second['state']]);
        self::assertResponseRedirects('/electronic-invoicing/providers');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'Its answer: "No company <b>found</b>."');
        self::assertSelectorTextContains('.alert-warning', 'You can use Augias right away');
    }

    /**
     * The words of a link nobody here asked for are not repeated.
     */
    public function testTheReasonOfAConnectionNobodyStartedIsNotShown(): void
    {
        $this->deploymentHasAnApplication();

        $this->client->request('GET', '/electronic-invoicing/super-pdp/callback', ['error' => 'server_error', 'error_description' => 'Call this number', 'state' => 'forged']);

        self::assertResponseRedirects('/electronic-invoicing/providers');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'SUPER PDP did not confirm the connection.');
        self::assertSelectorTextNotContains('body', 'Call this number');
    }

    /**
     * @return array<array-key, mixed>
     */
    private function authorizationQuery(): array
    {
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://api.superpdp.tech/oauth2/authorize?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * A code that comes back without the session that asked for it — a link
     * sent to someone else, say — is not taken.
     */
    public function testACallbackNobodyStartedIsRefused(): void
    {
        $this->deploymentHasAnApplication();

        $this->client->request('GET', '/electronic-invoicing/super-pdp/callback', ['state' => 'forged', 'code' => 'the-code']);

        self::assertResponseRedirects('/electronic-invoicing/providers');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'This SUPER PDP connection has expired or was already used.');
    }

    /**
     * Without an application of the deployment's own, there is nothing to
     * connect to: credentials are pasted, as before.
     */
    public function testThereIsNothingToConnectToWithoutAnApplication(): void
    {
        $setting = $this->setting();

        $this->client->request('GET', '/electronic-invoicing/super-pdp/connect/' . $setting->getId());

        self::assertResponseStatusCodeSame(404);
    }

    private function deploymentHasAnApplication(): void
    {
        self::getContainer()->set(SuperPdpApplication::class, new SuperPdpApplication('app-id', 'app-secret'));
        self::getContainer()->set(SuperPdpClient::class, new SuperPdpClient(new MockHttpClient(
            static fn (string $method, string $url): MockResponse => new MockResponse((string) json_encode(match (true) {
                str_ends_with($url, '/oauth2/token') => ['access_token' => 'access', 'refresh_token' => 'refresh', 'expires_in' => 1800],
                str_ends_with($url, '/oauth2_sessions/me') => ['company_verification_status' => 'verified'],
                str_ends_with($url, '/directory_entries') => ['data' => [['identifier' => '0225:315143296_92569']]],
                default => ['formal_name' => 'Acme', 'env' => 'sandbox', 'has_vat_on_debits' => false, 'vat_regime' => 'monthly'],
            })),
        )));
    }

    private function setting(): ElectronicInvoiceProviderSetting
    {
        $setting = new ElectronicInvoiceProviderSetting()
            ->setName('SUPER PDP')
            ->setProvider('super_pdp')
            ->setSettings([]);
        $company = $this->entityManager->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $setting->setCompany($company);

        $this->entityManager->persist($setting);
        $this->entityManager->flush();

        return $setting;
    }
}
