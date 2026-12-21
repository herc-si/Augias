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

namespace Augias\CoreBundle\Tests\Functional;

use Augias\AccountingBundle\AccountingSettings;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\CompanyProfessionalInsurance;
use Augias\CoreBundle\Company\ProfessionalInsurance;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\CoreBundle\Twig\Extension\BrandExtension;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * The professional insurance a craftsman must print on each quote and each
 * invoice (loi n° 96-603, art. 22-2), the decennial insurance of the building
 * trades first among them: nowhere to enter it before (recette du
 * 21/12/2026).
 */
#[CoversClass(CompanyProfessionalInsurance::class)]
#[CoversClass(ProfessionalInsurance::class)]
#[CoversClass(BrandExtension::class)]
#[Group('functional')]
final class ProfessionalInsuranceTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    private const string MENTION = 'Responsabilité civile décennale : AXA France IARD, 313 Terrasses de l\'Arche, 92727 Nanterre — contrat n° 1234567 — couverture géographique : France métropolitaine';

    private int $invoices = 0;

    public function testTheCompanyTabAsksForIt(): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        $this->em->clear();
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        $this->browser()
            ->actingAs($user)
            ->visit('/settings?section=system')
            ->assertSuccessful()
            ->assertSeeElement('#insurance-title')
            ->assertSeeElement('input[name="settings[company][insurance][kind]"]')
            ->assertSeeElement('input[name="settings[company][insurance][insurer]"]')
            ->assertSeeElement('input[name="settings[company][insurance][policy_number]"]')
            ->assertSeeElement('input[name="settings[company][insurance][coverage]"]');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function documents(): iterable
    {
        yield 'default invoice' => ['invoice', '@AugiasInvoice/Pdf/invoice.html.twig'];
        yield 'default quote' => ['quote', '@AugiasQuote/Pdf/quote.html.twig'];

        foreach (['augias', 'classic', 'compact', 'editorial', 'friendly', 'modern', 'monochrome', 'photographer', 'studio'] as $slug) {
            yield $slug . ' invoice' => ['invoice', '@AugiasInvoice/Templates/' . $slug . '/pdf.html.twig'];
            yield $slug . ' quote' => ['quote', '@AugiasQuote/Templates/' . $slug . '/pdf.html.twig'];
        }
    }

    #[DataProvider('documents')]
    public function testEachQuoteAndEachInvoiceCarriesItInEveryDesign(string $kind, string $template): void
    {
        $this->insured();

        $html = $this->render($template, $kind);

        self::assertStringContainsString(self::MENTION, $html);
        // Two lines more at the foot of each page: the body keeps clear of them.
        self::assertStringContainsString('margin-bottom: 33mm;', $html);
    }

    public function testTheOnlineQuoteAndInvoiceCarryIt(): void
    {
        $this->insured();

        self::assertStringContainsString(self::MENTION, $this->render('@AugiasInvoice/invoice_template.html.twig', 'invoice'));
        self::assertStringContainsString(self::MENTION, $this->render('@AugiasQuote/quote_template.html.twig', 'quote'));
        self::assertStringContainsString(self::MENTION, $this->render('@AugiasInvoice/Templates/augias/preview.html.twig', 'invoice'));
        self::assertStringContainsString(self::MENTION, $this->render('@AugiasQuote/Templates/augias/preview.html.twig', 'quote'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function onlinePages(): iterable
    {
        foreach (['augias', 'classic', 'compact', 'editorial', 'friendly', 'modern', 'monochrome', 'photographer', 'studio'] as $slug) {
            yield $slug . ' invoice' => ['invoice', '@AugiasInvoice/Templates/' . $slug . '/preview.html.twig'];
            yield $slug . ' quote' => ['quote', '@AugiasQuote/Templates/' . $slug . '/preview.html.twig'];
        }
    }

    /**
     * The page the client opens, in whatever design: only augias's carried
     * the VAT exemption, and none the insurance (21/12/2026).
     */
    #[DataProvider('onlinePages')]
    public function testEveryDesignsOnlinePageCarriesTheMentions(string $kind, string $template): void
    {
        $this->insured();
        $this->config()->set(AccountingSettings::VAT_EXEMPT, '1');

        $html = $this->render($template, $kind);

        self::assertSame(1, substr_count($html, self::MENTION));
        self::assertSame(1, substr_count($html, 'TVA non applicable, article 293 B du CGI'));
    }

    public function testWithTheInsurerAloneTheKindIsNamedPlainly(): void
    {
        $this->config()->set(CompanyProfessionalInsurance::INSURER, 'SMABTP');

        $html = $this->render('@AugiasInvoice/Pdf/invoice.html.twig', 'invoice');

        self::assertStringContainsString('Assurance professionnelle : SMABTP', $html);
        self::assertStringNotContainsString('contrat n°', $html);
    }

    public function testWithoutAnInsurerNothingIsPrinted(): void
    {
        $this->config()->set(CompanyProfessionalInsurance::KIND, 'Responsabilité civile décennale');
        $this->config()->set(CompanyProfessionalInsurance::COVERAGE, 'France métropolitaine');

        $html = $this->render('@AugiasInvoice/Pdf/invoice.html.twig', 'invoice');

        self::assertStringNotContainsString('Responsabilité civile décennale', $html);
        self::assertStringContainsString('margin-bottom: 25mm;', $html);
    }

    private function insured(): void
    {
        $this->config()->set(CompanyProfessionalInsurance::KIND, 'Responsabilité civile décennale');
        $this->config()->set(CompanyProfessionalInsurance::INSURER, 'AXA France IARD, 313 Terrasses de l\'Arche, 92727 Nanterre');
        $this->config()->set(CompanyProfessionalInsurance::POLICY_NUMBER, ' 1234567 ');
        $this->config()->set(CompanyProfessionalInsurance::COVERAGE, 'France métropolitaine');
    }

    private function render(string $template, string $kind): string
    {
        $_SERVER['AUGIAS_LOCALE'] = $_ENV['AUGIAS_LOCALE'] = 'fr_FR';
        self::getContainer()->get('translator')->setLocale('fr');

        $context = 'quote' === $kind ? ['quote' => $this->quote()] : ['invoice' => $this->invoice()];

        return html_entity_decode(self::getContainer()->get(Environment::class)->render($template, $context), ENT_QUOTES | ENT_HTML5);
    }

    private function invoice(): Invoice
    {
        $invoice = new Invoice();
        $invoice->setCompany($this->companyRef());
        $invoice->setClient($this->client());
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setInvoiceId('FACT-INSUR-' . ++$this->invoices);
        $invoice->setInvoiceDate(new DateTimeImmutable('2026-09-01'));
        $invoice->addLine(new Line()->setDescription('Pose de carrelage')->setPrice(12000)->setQty(1));
        $this->em->persist($invoice);
        $this->em->flush();

        return $invoice;
    }

    private function quote(): Quote
    {
        $quote = QuoteFactory::createOne([
            'company' => $this->companyRef(),
            'client' => $this->client(),
            'status' => QuoteStatus::Pending,
            'archived' => null,
        ]);

        $managed = $this->em->find(Quote::class, $quote->getId());
        self::assertInstanceOf(Quote::class, $managed);

        return $managed;
    }

    private function client(): Client
    {
        $client = $this->em->getRepository(Client::class)->findOneBy(['name' => 'Insurance Client'])
            ?? ClientFactory::createOne(['company' => $this->company, 'name' => 'Insurance Client', 'currencyCode' => 'EUR']);

        $managed = $this->em->find(Client::class, $client->getId());
        self::assertInstanceOf(Client::class, $managed);

        return $managed;
    }

    private function companyRef(): Company
    {
        $company = $this->em->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        return $company;
    }

    private function config(): SystemConfig
    {
        return self::getContainer()->get(SystemConfig::class);
    }
}
