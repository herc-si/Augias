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

namespace Augias\SaasBundle\Tests\Functional;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\CompanyCoverage;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Action\ClientCompaniesAction;
use Augias\SaasBundle\Action\SwitchClientsOnlyAction;
use Augias\SaasBundle\EventSubscriber\ClientsOnlyHomeListener;
use Augias\SaasBundle\Feature\Feature;
use Augias\SaasBundle\Subscription\ClientsOnlySwitch;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\KernelBrowser;
use Zenstruck\Browser\Test\HasBrowser;
use function md5;

/**
 * Someone who does the invoicing of craftspeople subscribes in the name of
 * their own company without managing it in Augias (Rémi, 27/12/2026).
 */
#[CoversClass(ClientCompaniesAction::class)]
#[CoversClass(SwitchClientsOnlyAction::class)]
#[CoversClass(ClientsOnlyHomeListener::class)]
#[CoversClass(ClientsOnlySwitch::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class ClientsOnlyCompanyTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    private User $owner;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The hosted service, as `saas_enabled` reads it.
        $_SERVER['AUGIAS_PLATFORM'] = $_ENV['AUGIAS_PLATFORM'] = 'saas';
    }

    #[Override]
    protected function tearDown(): void
    {
        unset($_SERVER['AUGIAS_PLATFORM'], $_ENV['AUGIAS_PLATFORM']);

        parent::tearDown();
    }

    public function testTheSetupAsksOnlyWhoTheCompanyIs(): void
    {
        $user = $this->user();
        $user->setTotpSecret('');
        $this->em->flush();

        $this->browser()
            ->actingAs($user)
            ->visit('/onboarding')
            ->assertSee('What do you want to manage in Augias?')
            ->fillField('form[company][companyName]', 'Paul Secretariat')
            ->selectFieldOption('form[company][companyCurrency]', 'EUR')
            ->selectFieldOption('form[company][clientsOnly]', '1')
            ->click('Continue')
            ->assertOn('/onboarding/identity')
            ->assertSee('used on the invoices for your subscription')
            ->assertNotSeeElement('[name="company_identity[revenueBook]"]')
            ->fillField('company_identity[siren]', '306138900')
            ->fillField('company_identity[siret]', '30613890001294')
            ->checkField('company_identity[vatExempt]')
            ->fillField('company_identity[street1]', '4 boulevard de Mons')
            ->fillField('company_identity[zip]', '59650')
            ->fillField('company_identity[city]', "Villeneuve-d'Ascq")
            ->click('Continue')
            ->assertOn('/onboarding/security')
            ->assertSee('Step 3 of 3')
            ->click('Later')
            ->assertOn('/billing/companies')
            ->assertSee('Your account is ready')
            ->assertNotSeeElement('.breadcrumb')
            ->assertSee('No client company yet');

        $company = $this->em->getRepository(Company::class)->findOneBy(['name' => 'Paul Secretariat']);
        self::assertInstanceOf(Company::class, $company);
        self::assertTrue($company->isClientsOnly());
    }

    public function testItsHomeListsTheClientCompaniesAndNothingToInvoiceWith(): void
    {
        $this->owner = $this->user();
        $host = $this->company('Paul Secretariat', SubscriptionStatus::ACTIVE, 5, true);
        $this->cover($this->company('Plumber Co', SubscriptionStatus::PENDING), $host);

        $browser = $this->open($host)
            ->visit('/dashboard')
            ->assertOn('/billing/companies')
            ->assertSee('Plumber Co')
            ->assertSee('Client companies: 1 of the 5')
            ->assertSeeElement('[data-test="add-client-company"]')
            ->assertNotSeeElement('a[href="/invoices/"]')
            ->assertNotSeeElement('a[href="/accounting/"]')
            ->assertNotSeeElement('.global-search');

        foreach (['/invoices/', '/quotes/', '/bills/', '/clients/', '/accounting/', '/invoices/create', '/tax/rates', '/settings/e-invoicing'] as $url) {
            $browser->visit($url);
            self::assertContains($browser->client()->getResponse()->getStatusCode(), [403, 404], $url);
        }

        $browser->visit('/invoices/')->assertStatus(403)->assertSee('only there to manage those of your clients');

        foreach (['/configuration', '/settings', '/users/', '/billing/', '/profile/exports'] as $url) {
            $browser->visit($url)->assertSuccessful();
        }

        $browser->visit('/billing/')->assertSee('1 of 5')->assertSee('takes no place');
    }

    public function testAClientCompanyOpensAsUsual(): void
    {
        $this->owner = $this->user();
        $host = $this->company('Paul Secretariat', SubscriptionStatus::ACTIVE, 5, true);
        $plumber = $this->company('Plumber Co', SubscriptionStatus::PENDING);
        $this->cover($plumber, $host);

        $this->open($plumber)
            ->visit('/dashboard')->assertOn('/dashboard')
            ->visit('/invoices/')->assertSuccessful();
    }

    public function testTheTrialCoversAClientCompany(): void
    {
        $this->owner = $this->user();
        $host = $this->company('Paul Secretariat', SubscriptionStatus::TRIAL, 1, true);

        $browser = $this->open($host)
            ->visit('/create-company')
            ->assertSee('The subscription of Paul Secretariat will cover this company')
            ->fillField('company[name]', 'Plumber Co')
            ->click('Create Company')
            ->assertOn('/dashboard')
            ->visit('/invoices/')->assertSuccessful();

        $browser->visit('/select-company/' . $host->getId())
            ->visit('/billing/companies')
            ->assertSee('Plumber Co')
            ->assertSeeElement('[data-test="no-room"]')
            ->assertNotSeeElement('[data-test="add-client-company"]');
    }

    /**
     * The company of a second client, made while the plan is full, would take
     * a plan in that client's name: the agency's plan is offered first.
     */
    public function testAFullPlanIsChangedBeforeAnotherClientIsAdded(): void
    {
        $this->owner = $this->user();
        $host = $this->company('Paul Secretariat', SubscriptionStatus::TRIAL, 1, true);
        $this->cover($this->company('Plumber Co', SubscriptionStatus::PENDING), $host);

        $this->open($host)
            ->visit('/create-company')
            ->assertSeeElement('[data-test="agency-without-room"]')
            ->assertSee('The plan of Paul Secretariat has no room left')
            ->assertNotSee('Payment required')
            ->click('See the plan')
            ->assertOn('/billing/companies')
            ->assertSeeElement('[data-test="no-room"]');
    }

    public function testTheOwnerSwitchesBothWays(): void
    {
        $this->owner = $this->user();
        $host = $this->company('Paul Secretariat', SubscriptionStatus::ACTIVE, 5);

        $this->open($host)
            ->visit('/billing/')
            ->click("Manage only my clients' companies")
            ->assertOn('/billing/companies')
            ->assertSee('only there for the subscription')
            ->click('Manage my company too')
            ->assertOn('/dashboard')
            ->visit('/invoices/')->assertSuccessful();
    }

    public function testACompanyWithClientsIsStillManaged(): void
    {
        $this->owner = $this->user();
        $host = $this->company('Paul Secretariat', SubscriptionStatus::ACTIVE, 5);
        ClientFactory::createOne(['company' => $host]);

        $this->open($host)
            ->visit('/billing/')
            ->assertNotSeeElement('[data-test="clients-only-offer"]');
    }

    public function testManagingItTakesAPlaceTheFullPlanDoesNotHave(): void
    {
        $this->owner = $this->user();
        $host = $this->company('Paul Secretariat', SubscriptionStatus::ACTIVE, 2, true);
        $this->cover($this->company('Plumber Co', SubscriptionStatus::PENDING), $host);
        $this->cover($this->company('Painter Co', SubscriptionStatus::PENDING), $host);

        $this->open($host)
            ->visit('/billing/companies')
            ->assertSee('Painter Co')
            ->assertSee('none is left')
            ->assertNotSee('Manage my company too');
    }

    public function testOnlyTheOwnerSwitches(): void
    {
        $this->owner = $this->user();
        $host = $this->company('Paul Secretariat', SubscriptionStatus::ACTIVE, 5, true, CompanyRole::Admin);

        $this->open($host)
            ->visit('/billing/companies')
            ->assertNotSee('Manage my company too')
            ->post('/billing/companies/own')
            ->assertStatus(403);
    }

    private function open(Company $company): KernelBrowser
    {
        return $this->browser()->actingAs($this->owner)->visit('/select-company/' . $company->getId());
    }

    private function user(): User
    {
        $user = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function cover(Company $covered, Company $host): void
    {
        $this->em->persist(new CompanyCoverage($covered, $host, new DateTimeImmutable()));
        $this->em->flush();
    }

    private function company(string $name, SubscriptionStatus $status, int $companies = 1, bool $clientsOnly = false, CompanyRole $role = CompanyRole::Owner): Company
    {
        $plan = new Plan()->setName($name . ' plan')->setPlanId('price_' . md5($name))->setPrice(1000);
        $this->em->persist($plan);
        $this->em->persist(new PlanFeature()->setPlan($plan)->setFeatureKey(Feature::Companies->value)->setType(FeatureType::INTEGER)->setValue($companies));

        $company = CompanyFactory::createOne(['name' => $name]);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);
        $company->setClientsOnly($clientsOnly);
        $this->owner->addCompany($company, $role);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($plan)->setStatus($status)
            ->setStartDate(new DateTimeImmutable('-1 day'))
            ->setEndDate(new DateTimeImmutable('+1 month'));
        $this->em->persist($subscription);
        $this->em->flush();

        return $company;
    }
}
