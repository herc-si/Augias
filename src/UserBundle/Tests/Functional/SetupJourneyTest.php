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

namespace Augias\UserBundle\Tests\Functional;

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Company\CompanyBankDetails;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\SettingsBundle\SystemConfig;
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
use function str_replace;

/**
 * A new account is taken from its company to its first invoice, the client
 * last (Rémi, 23/11/2026): who the company is, its documents, the second
 * factor, electronic invoicing, then a first client.
 */
#[CoversClass(SetupJourney::class)]
#[Group('functional')]
final class SetupJourneyTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;
    use EnsureApplicationInstalled;

    /**
     * Four steps since 30/11/2026: electronic invoicing and a first invoice
     * are set up from their own pages, after signing up.
     */
    public function testANewAccountGoesFromItsCompanyToItsSecondFactor(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('jo@journey.test'));

        $this->startWithCompany($browser)
            ->assertOn('/onboarding/identity')
            ->assertSee('Step 2 of 4')
            ->assertSee('Your company');

        $this->saveIdentity($browser)
            ->assertOn('/onboarding/documents')
            ->fillField('form[bankName]', 'Banque Populaire')
            ->fillField('form[iban]', 'FR76 3000 6000 0112 3456 7890 189')
            ->click('Continue')
            ->assertOn('/onboarding/security')
            ->assertSee('Protect your account')
            ->click('Later')
            ->assertOn('/dashboard')
            ->assertSee('What you left for later is waiting');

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

    public function testAMistypedIbanDoesNotLoseTheLogo(): void
    {
        $logo = (string) tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($logo, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));

        $browser = $this->browser()->actingAs($this->createUser('jo@journey.test'));
        $this->startWithCompany($browser);

        try {
            $this->saveIdentity($browser)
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

    public function testWhoTheCompanyIsCannotBeLeftForLater(): void
    {
        $browser = $this->browser()->actingAs($this->createUser('jo@journey.test'));

        $this->startWithCompany($browser)->assertOn('/onboarding/identity')->assertNotSee('Later');

        // Nor jumped past.
        $browser->visit('/onboarding/security')->assertOn('/onboarding/identity');
    }

    /**
     * The two steps taken out: an address kept from before leads back into
     * the journey, not to an error.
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
            ->assertSee('Step 1 of 4')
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
