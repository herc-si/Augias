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

namespace Augias\TaxBundle\Tests\Action;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Action\AddStandardRates;
use Augias\TaxBundle\Entity\Tax;
use Augias\TaxBundle\Service\StandardVatRates;
use Augias\TaxBundle\Service\TaxAvailability;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A company that charges VAT and has no rate is told so on a new invoice or
 * quote, and gets the French rates from there in one click (21/12/2026).
 */
#[CoversClass(AddStandardRates::class)]
#[CoversClass(StandardVatRates::class)]
#[CoversClass(TaxAvailability::class)]
final class AddStandardRatesTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $browser;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();

        $this->browser = self::createClient();
        $this->browser->disableReboot();

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $this->browser->loginUser($user);
    }

    public function testACompanyChargingVatWithoutARateGetsThemFromTheNewInvoice(): void
    {
        $this->chargesVat(true);
        $client = $this->client();

        $crawler = $this->browser->request('GET', '/invoices/create/' . $client->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#vat-rates-missing');

        $this->browser->submit($crawler->filter('#vat-rates-missing button')->form(), [], ['HTTP_REFERER' => 'http://localhost/invoices/create/' . $client->getId()]);

        self::assertResponseRedirects('/invoices/create/' . $client->getId());
        self::assertSame(['TVA 20 %', 'TVA 10 %', 'TVA 5,5 %', 'TVA 2,1 %'], $this->rateNames());

        $this->browser->followRedirect();
        self::assertSelectorNotExists('#vat-rates-missing');
        self::assertSelectorTextContains('.alert-success, .toast, [role="alert"]', 'French VAT rates were added');
    }

    public function testTheQuoteSaysItToo(): void
    {
        $this->chargesVat(true);

        $this->browser->request('GET', '/quotes/create/' . $this->client()->getId());

        self::assertSelectorExists('#vat-rates-missing');
    }

    public function testNothingIsSaidUnderTheFranchise(): void
    {
        $this->chargesVat(false);

        $this->browser->request('GET', '/invoices/create/' . $this->client()->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#vat-rates-missing');
    }

    public function testARateOfItsOwnIsKeptAndNothingIsAdded(): void
    {
        $this->chargesVat(true);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new Tax()->setName('TVA Corse 13 %')->setRate(13.0)->setType(Tax::TYPE_EXCLUSIVE)->setCompany($entityManager->getReference(Company::class, $this->company->getId())));
        $entityManager->flush();

        self::assertFalse(self::getContainer()->get(StandardVatRates::class)->provideIfNone());

        $this->browser->request('GET', '/invoices/create/' . $this->client()->getId());
        self::assertSelectorNotExists('#vat-rates-missing');
        self::assertSame(['TVA Corse 13 %'], $this->rateNames());
    }

    public function testAForgedRequestAddsNothing(): void
    {
        $this->chargesVat(true);

        $this->browser->request('POST', '/tax/rates/standard', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->rateNames());
    }

    public function testItGoesBackToThisSiteOnly(): void
    {
        $this->chargesVat(true);
        $crawler = $this->browser->request('GET', '/quotes/create/' . $this->client()->getId());

        $this->browser->submit($crawler->filter('#vat-rates-missing button')->form(), [], ['HTTP_REFERER' => 'https://elsewhere.example/phish']);

        self::assertResponseRedirects('/tax/rates');
    }

    private function chargesVat(bool $charges): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, $charges ? '0' : '1');
    }

    private function client(): Client
    {
        return ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
    }

    /**
     * @return list<string>
     */
    private function rateNames(): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return array_map(
            static fn (Tax $tax): string => (string) $tax->getName(),
            $entityManager->getRepository(Tax::class)->findBy(['company' => $this->company->getId()], ['rate' => 'DESC']),
        );
    }
}
