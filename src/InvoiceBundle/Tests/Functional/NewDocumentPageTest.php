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

namespace Augias\InvoiceBundle\Tests\Functional;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\CoreBundle\Billing\TermsDocument;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\QuoteBundle\Entity\Line as QuoteLine;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The pages that open a new invoice or quote, as a browser gets them. The
 * pages built the form before the component put in its defaults, and the
 * component kept that form: no document ever got its default terms (late
 * penalties, the €40 fee) nor its client's contact ticked (recette,
 * 21/12/2026). Tests that mounted the component alone could not see it.
 */
#[CoversNothing]
final class NewDocumentPageTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string INVOICE_BUSINESS = 'Pénalités de retard : trois fois le taux d’intérêt légal. Indemnité forfaitaire de 40 €.';

    private const string INVOICE_INDIVIDUAL = 'Paiement à 30 jours.';

    private const string QUOTE_INDIVIDUAL = 'Devis valable 30 jours.';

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

        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(TermsDocument::Invoice->settingKey(true), self::INVOICE_BUSINESS);
        $config->set(TermsDocument::Invoice->settingKey(false), self::INVOICE_INDIVIDUAL);
        $config->set(TermsDocument::Quote->settingKey(false), self::QUOTE_INDIVIDUAL);
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function clientTypes(): iterable
    {
        yield 'a business' => [true, self::INVOICE_BUSINESS];
        yield 'a private individual' => [false, self::INVOICE_INDIVIDUAL];
    }

    #[DataProvider('clientTypes')]
    public function testANewInvoiceOpensWithItsClientsTermsAndContact(bool $business, string $terms): void
    {
        $client = $this->client($business);

        $crawler = $this->browser->request('GET', '/invoices/create/' . $client->getId());

        self::assertResponseIsSuccessful();
        self::assertSame($terms, $this->terms($crawler, 'invoice'));
        self::assertSame(['checked'], $crawler->filter('input[name="invoice[users][]"]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
    }

    public function testANewQuoteOpensWithItsClientsTermsAndContact(): void
    {
        $client = $this->client(false);

        $crawler = $this->browser->request('GET', '/quotes/create/' . $client->getId());

        self::assertResponseIsSuccessful();
        self::assertSame(self::QUOTE_INDIVIDUAL, $this->terms($crawler, 'quote'));
        self::assertSame(['checked'], $crawler->filter('input[name="quote[users][]"]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
    }

    public function testAnInvoiceFromAQuoteAddressesTheQuotesClient(): void
    {
        $client = $this->client(false);
        // Quote lines take their company from the selected one.
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());
        $quote = QuoteFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => QuoteStatus::Accepted,
            'archived' => null,
            'terms' => null,
            'users' => $client->getContacts()->toArray(),
            'lines' => [new QuoteLine()->setDescription('Pose')->setPrice(BigInteger::of(5500))->setQty(3)->setTotal(BigInteger::of(16500))],
        ]);

        $crawler = $this->browser->request('GET', '/invoices/from-quote/' . $quote->getId());

        self::assertResponseIsSuccessful();
        self::assertSame(self::INVOICE_INDIVIDUAL, $this->terms($crawler, 'invoice'));
        self::assertSame(['checked'], $crawler->filter('input[name="invoice[users][]"]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
    }

    private function client(bool $business): Client
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'contacts' => [], 'isCompany' => $business]);
        $client->addContact(ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'sophie@example.org']));

        return $client;
    }

    private function terms(Crawler $crawler, string $form): string
    {
        return trim($crawler->filter(sprintf('textarea[name="%s[terms]"]', $form))->text(''));
    }
}
