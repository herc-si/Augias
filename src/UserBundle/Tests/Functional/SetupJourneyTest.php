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

namespace Augias\UserBundle\Tests\Functional;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Regime\Fr\LiberalProfessionRegime;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Company\CompanyBankDetails;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Enum\CompanyWorkflow;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\SettingsBundle\Entity\Setting;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\Tax;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Onboarding\Journey\SetupJourney;
use Augias\UserBundle\Test\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SensitiveParameter;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Browser\KernelBrowser;
use Zenstruck\Browser\Test\HasBrowser;
use function date;
use function str_replace;

/**
 * A new account is taken from its company to its second factor: who the
 * company is, its electronic invoicing platform, its documents, then the
 * second factor.
 */
#[CoversClass(SetupJourney::class)]
#[Group('functional')]
final class SetupJourneyTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;
    use EnsureApplicationInstalled;

    /**
     * Five steps since 09/12/2026: electronic invoicing is back as one screen
     * that can be left for later — and then the journey does not end on
     * "everything is set up".
     */
    public function testANewAccountGoesFromItsCompanyToItsSecondFactor(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('jo@journey.test'));

        $this->startWithCompany($browser)
            ->assertOn('/onboarding/identity')
            ->assertSee('Step 2 of 5')
            ->assertSee('Your company');

        $this->saveIdentity($browser)
            ->assertOn('/onboarding/einvoicing')
            ->assertSee('Step 3 of 5')
            ->assertSee('It is not active until your SUPER PDP account is connected')
            ->click('Later')
            ->assertOn('/onboarding/documents')
            ->fillField('form[bankName]', 'Banque Populaire')
            ->fillField('form[iban]', 'FR76 3000 6000 0112 3456 7890 189')
            ->click('Continue')
            ->assertOn('/onboarding/security')
            ->assertSee('Protect your account')
            ->click('Later')
            ->assertOn('/dashboard')
            ->assertSee('electronic invoicing is not active yet')
            ->assertNotSee('all set up')
            ->assertSeeElement('#einvoicing-not-connected');

        // No client, no invoice made on the way.
        self::assertSame(0, $this->em->getRepository(Client::class)->count([]));
        self::assertSame(0, $this->em->getRepository(Invoice::class)->count([]));

        $config = self::getContainer()->get(SystemConfig::class);
        self::assertInstanceOf(SystemConfig::class, $config);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'jo@journey.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame('FR7630006000011234567890189', str_replace(' ', '', (string) $config->get(CompanyBankDetails::IBAN, $user->getCompanies()->first() ?: null)));

        $browser->visit('/onboarding')->assertOn('/dashboard');
    }

    /**
     * Paid without invoicing: income and expenses first, in books open from
     * the start, and nothing about invoices on the home page.
     */
    public function testAHealthProfessionalStartsWithIncomeAndExpenses(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('nurse@journey.test'))
            ->visit('/onboarding')
            ->fillField('form[company][companyName]', 'Cabinet Morel')
            ->selectFieldOption('form[company][companyCurrency]', 'EUR')
            ->selectFieldOption('form[company][workflow]', CompanyWorkflow::IncomeAndExpenses->value)
            ->click('Continue')
            // The books are settled: no question about a micro-entrepreneur's.
            ->assertNotSeeElement('[name="company_identity[revenueBook]"]');

        $this->saveIdentity($browser)
            ->click('Later')
            ->click('Later')
            ->click('Later')
            ->assertOn('/dashboard')
            ->assertSee('Income this month')
            ->assertSee('Import your bank statement')
            ->assertNotSee('Send your first invoice')
            ->visit('/accounting/book/purchase/entry/add')
            ->assertSuccessful()
            ->assertSee('New expense')
            ->visit('/accounting/book/revenue/entry/add')
            ->assertSuccessful()
            ->assertSee("Never a patient's name")
            // One activity, no VAT: neither is asked.
            ->assertNotSeeElement('[name="ledger_entry[activityNature]"]')
            ->assertNotSeeElement('[name="ledger_entry[tax]"]')
            ->visit('/accounting/book/revenue')
            ->assertSee('Everything you receive')
            ->visit('/accounting/book/expense')
            ->assertStatus(404)
            ->visit('/accounting')
            ->assertSuccessful();

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'nurse@journey.test']);
        self::assertInstanceOf(User::class, $user);
        $company = $user->getCompanies()->first();
        self::assertInstanceOf(Company::class, $company);
        $config = self::getContainer()->get(SystemConfig::class);
        self::assertSame(LiberalProfessionRegime::CODE, $config->get(AccountingSettings::REGIME, $company));
        self::assertTrue($config->isVatExempt($company));
        self::assertSame('Exonération de TVA, article 261, 4-1° du CGI', $config->vatExemptMention($company));
    }

    public function testAMistypedIbanDoesNotLoseTheLogo(): void
    {
        $logo = (string) tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($logo, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));

        $browser = $this->browser()->actingAs($this->createUser('jo@journey.test'));
        $this->startWithCompany($browser);

        try {
            $this->saveIdentity($browser)
                ->assertOn('/onboarding/einvoicing')
                ->click('Later')
                ->assertOn('/onboarding/documents')
                ->assertNotSee('Your logo is saved')
                ->attachFile('form[logo]', $logo)
                ->fillField('form[bankName]', 'Banque Populaire')
                ->fillField('form[iban]', 'FR76 3000 6000 0112 3456 7890 188')
                ->click('Continue')
                ->assertOn('/onboarding/documents')
                ->assertSee('not a valid International Bank Account Number')
                ->assertSee('Your logo is saved');
        } finally {
            unlink($logo);
        }

        $config = self::getContainer()->get(SystemConfig::class);
        self::assertInstanceOf(SystemConfig::class, $config);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'jo@journey.test']);
        self::assertInstanceOf(User::class, $user);
        $company = $user->getCompanies()->first() ?: null;
        self::assertStringStartsWith('png|', (string) $config->get('system/company/logo', $company));
        self::assertSame('Banque Populaire', $config->get(CompanyBankDetails::BANK_NAME, $company));
        self::assertSame('', (string) $config->get(CompanyBankDetails::IBAN, $company));

        // Corrected, without choosing the logo again.
        $browser
            ->fillField('form[iban]', 'FR76 3000 6000 0112 3456 7890 189')
            ->click('Continue')
            ->assertOn('/onboarding/security');
        self::assertStringStartsWith('png|', (string) $config->get('system/company/logo', $company));
    }

    /**
     * E-reporting is not asked at sign-up: it is on for a new company, and the
     * electronic invoicing step says so and where to turn it off (Rémi, 09/12/2026).
     */
    public function testEReportingIsOnWithoutBeingAskedAndTheStepSaysWhereToTurnItOff(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('eve@journey.test'));
        $this->startWithCompany($browser)
            ->assertNotSeeElement('[name="company_identity[reportsPrivateSales]"]');

        $this->saveIdentity($browser)
            ->assertOn('/onboarding/einvoicing')
            ->assertSeeElement('#onboarding-ereporting a[href$="#ereporting-switch"]');

        $this->em->clear();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'eve@journey.test']);
        self::assertInstanceOf(User::class, $user);
        $company = $user->getCompanies()->first();
        self::assertInstanceOf(Company::class, $company);

        $settings = $this->em->getRepository(Setting::class);
        foreach ([SystemConfig::EREPORTING_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH] as $path) {
            $setting = $settings->findOneBy(['company' => $company->getId(), 'key' => $path]);
            self::assertInstanceOf(Setting::class, $setting, $path);
            self::assertSame(date('Y-m-d'), $setting->getValue(), $path);
        }
    }

    /**
     * Connected — here, a platform set up by hand — the step is passed over,
     * and the dashboard has nothing to warn about.
     */
    public function testAConnectedPlatformPassesTheStepAndSilencesTheBanner(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('jo@journey.test'));
        $this->saveIdentity($this->startWithCompany($browser))->assertOn('/onboarding/einvoicing');

        $this->em->clear();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'jo@journey.test']);
        self::assertInstanceOf(User::class, $user);
        $first = $user->getCompanies()->first();
        self::assertInstanceOf(Company::class, $first);
        $company = $this->em->getReference(Company::class, $first->getId());
        $setting = new ElectronicInvoiceProviderSetting();
        $setting->setCompany($company)->setName('Test')->setProvider('test_provider')->setSettings([])->setActive(true);
        $this->em->persist($setting);
        $this->em->flush();

        $browser->visit('/onboarding')
            ->assertOn('/onboarding/documents')
            ->visit('/dashboard')
            ->assertNotSeeElement('#einvoicing-not-connected');
    }

    /**
     * "I charge VAT" left the company without a single rate: the tax field
     * never showed, and its invoices went out without VAT (21/12/2026).
     */
    public function testACompanyThatChargesVatGetsTheFrenchRates(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('vat@journey.test'));

        $this->startWithCompany($browser)
            ->assertOn('/onboarding/identity')
            ->fillField('company_identity[siren]', '306138900')
            ->fillField('company_identity[siret]', '30613890001294')
            ->selectFieldOption('company_identity[vatExempt]', '0')
            ->fillField('company_identity[vatNumber]', 'FR51306138900')
            ->fillField('company_identity[street1]', '4 boulevard de Mons')
            ->fillField('company_identity[zip]', '59650')
            ->fillField('company_identity[city]', "Villeneuve-d'Ascq")
            ->click('Continue')
            ->assertOn('/onboarding/einvoicing');

        self::assertSame(['TVA 20 %' => 20.0, 'TVA 10 %' => 10.0, 'TVA 5,5 %' => 5.5, 'TVA 2,1 %' => 2.1], $this->ratesOf('vat@journey.test'));
    }

    public function testACompanyUnderTheFranchiseGetsNoRate(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('franchise@journey.test'));

        $this->saveIdentity($this->startWithCompany($browser))->assertOn('/onboarding/einvoicing');

        self::assertSame([], $this->ratesOf('franchise@journey.test'));
    }

    public function testWhoTheCompanyIsCannotBeLeftForLater(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('jo@journey.test'));

        $this->startWithCompany($browser)->assertOn('/onboarding/identity')->assertNotSee('Later');

        // Nor jumped past.
        $browser->visit('/onboarding/security')->assertOn('/onboarding/identity');
    }

    /**
     * The step taken out, and one not reached yet: an address kept from
     * before leads back into the journey, not to an error.
     */
    public function testTheStepsTakenOutLeadBackToTheJourney(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('jo@journey.test'));
        $this->startWithCompany($browser);

        foreach (['/onboarding/einvoicing', '/onboarding/first_invoice'] as $address) {
            $browser->visit($address)->assertOn('/onboarding/identity');
        }
    }

    public function testSigningInAgainPicksTheJourneyUpWhereItStopped(): void
    {
        $user = $this->createUser('jo@journey.test');
        $this->startWithCompany($this->browser()->actingAs($user));

        $this->browser()
            ->visit('/login')
            ->fillField('_username', 'jo@journey.test')
            ->fillField('_password', 'password')
            ->click('Sign in')
            ->assertOn('/onboarding/identity');
    }

    public function testAnInvitedAccountSkipsTheJourney(): void
    {
        $company = CompanyFactory::createOne();
        $user = UserFactory::createOne(['email' => 'invited@journey.test', 'companies' => [$company]]);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        $user->setPassword($hasher->hashPassword($user, 'password'));
        $this->em->flush();

        $this->browser()
            ->visit('/login')
            ->fillField('_username', 'invited@journey.test')
            ->fillField('_password', 'password')
            ->click('Sign in')
            ->assertOn('/dashboard');
    }

    private function startWithCompany(KernelBrowser $browser): KernelBrowser
    {
        return $browser
            ->visit('/onboarding')
            ->assertSee('Step 1 of 5')
            ->fillField('form[company][companyName]', 'Acme')
            ->selectFieldOption('form[company][companyCurrency]', 'EUR')
            ->click('Continue');
    }

    private function saveIdentity(KernelBrowser $browser): KernelBrowser
    {
        return $browser
            ->assertOn('/onboarding/identity')
            ->fillField('company_identity[siren]', '306138900')
            ->fillField('company_identity[siret]', '30613890001294')
            ->checkField('company_identity[vatExempt]')
            ->fillField('company_identity[street1]', '4 boulevard de Mons')
            ->fillField('company_identity[zip]', '59650')
            ->fillField('company_identity[city]', "Villeneuve-d'Ascq")
            ->click('Continue');
    }

    /**
     * @return array<string, float>
     */
    private function ratesOf(string $email): array
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);
        $company = $user->getCompanies()->first();
        self::assertInstanceOf(Company::class, $company);

        $rates = [];
        foreach ($this->em->getRepository(Tax::class)->findBy(['company' => $company], ['rate' => 'DESC']) as $tax) {
            $rates[(string) $tax->getName()] = (float) $tax->getRate();
        }

        return $rates;
    }

    private function createUser(string $email, #[SensitiveParameter] string $password = 'password'): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setEnabled(true);
        $user->setVerified(true);

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        $user->setPassword($hasher->hashPassword($user, $password));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
