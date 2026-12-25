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

namespace Augias\CoreBundle\Tests\Company;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Company\DocumentLanguage;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Listener\DocumentEmailLanguageListener;
use Augias\CoreBundle\Listener\LocaleRequestListener;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Email\InvoiceEmail;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\UserSettingType;
use Augias\UserBundle\Repository\UserSettingRepositoryInterface;
use Augias\UserBundle\Test\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The member reads the application in their language; the client reads the
 * company's, whoever sends the document.
 */
#[CoversClass(DocumentLanguage::class)]
#[CoversClass(DocumentEmailLanguageListener::class)]
#[CoversClass(LocaleRequestListener::class)]
final class DocumentLanguageTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();

        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());
    }

    public function testTheInterfaceFollowsTheMember(): void
    {
        $this->companyWrites('en');
        $this->signInReading('fr');

        $this->client->request('GET', '/invoices/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Factures');
        self::assertSelectorTextContains('body', 'Tableau de bord');
    }

    public function testTheClientsPageFollowsTheCompany(): void
    {
        $this->companyWrites('fr');
        $invoice = $this->invoice();

        $this->client->request('GET', '/view/invoice/' . $invoice->getUuid());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Date de facture');
        self::assertSelectorTextNotContains('body', 'Invoice date');
    }

    public function testAnEmailAndItsDocumentFollowTheCompany(): void
    {
        $this->companyWrites('en');
        $invoice = $this->invoice();

        $switcher = self::getContainer()->get(LocaleSwitcher::class);
        self::assertInstanceOf(LocaleSwitcher::class, $switcher);
        $switcher->setLocale('fr');

        $language = self::getContainer()->get(DocumentLanguage::class);
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        try {
            self::assertSame('en', $language->in($invoice->getCompany(), static fn (): string => $translator->getLocale()));
            self::assertSame('fr', $translator->getLocale(), 'The member keeps reading in their language.');

            self::getContainer()->get(MailerInterface::class)->send(new InvoiceEmail($invoice));

            $email = self::getMailerMessage();
            self::assertInstanceOf(InvoiceEmail::class, $email);
            self::assertSame('en', $email->getLocale());
            self::assertStringStartsWith('Invoice ', (string) $email->getSubject());
            self::assertStringNotContainsString('Bonjour', (string) $email->getHtmlBody());
        } finally {
            $switcher->reset();
        }
    }

    private function companyWrites(string $locale): void
    {
        self::getContainer()->get(SystemConfig::class)->set(SystemConfig::LOCALE_CONFIG_PATH, $locale);
    }

    private function signInReading(string $locale): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        self::getContainer()->get(UserSettingRepositoryInterface::class)->saveSetting($user, UserSettingType::Locale, $locale);
        $this->client->loginUser($user);
    }

    private function invoice(): Invoice
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $contact = ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'client@example.org']);
        $company = self::getContainer()->get(EntityManagerInterface::class)->getReference(Company::class, $this->company->getId());

        $invoice = InvoiceFactory::createOne(['company' => $company, 'client' => $client, 'users' => [$contact], 'status' => InvoiceStatus::Pending, 'archived' => null]);
        self::assertInstanceOf(Invoice::class, $invoice);

        return $invoice;
    }
}
