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

use Augias\CoreBundle\Company\CareProfile;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * The service is not certified to host health data: nothing on it invites a
 * health professional in. Their profile stays for whoever installs Augias.
 */
#[CoversClass(CareProfile::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class CareProfileNotOfferedTest extends WebTestCase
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

    public function testAnAccountIsSetUpWithoutTheQuestion(): void
    {
        $user = $this->user();
        $user->setTotpSecret('');
        $this->em->flush();

        $this->browser()
            ->actingAs($user)
            ->visit('/onboarding')
            ->assertNotSeeElement('[name="form[company][workflow]"]')
            ->fillField('form[company][companyName]', 'Cabinet Morel')
            ->selectFieldOption('form[company][companyCurrency]', 'EUR')
            ->click('Continue')
            ->assertOn('/onboarding/identity');
    }

    public function testACompanyIsCreatedWithoutTheQuestion(): void
    {
        $this->owner = $this->user();
        $this->company();

        $this->browser()->actingAs($this->owner)
            ->visit('/create-company')
            ->assertSuccessful()
            ->assertSeeElement('[name="company[name]"]')
            ->assertNotSeeElement('[name="company[workflow]"]');
    }

    public function testTheSettingsOfferNeitherTheActivityNorTheCareExemption(): void
    {
        $this->owner = $this->user();
        $company = $this->company();

        $this->browser()->actingAs($this->owner)
            ->visit('/select-company/' . $company->getId())
            ->visit('/settings?section=system')
            ->assertSuccessful()
            ->assertSeeElement('[name="settings[company][company_name]"]')
            ->assertNotSeeElement('[name="settings[company][workflow]"]')
            ->visit('/settings?section=accounting')
            ->assertSuccessful()
            ->assertSeeElement('[name="settings[vat_exempt]"]')
            ->assertNotSeeElement('[name="settings[vat_exempt_ground]"]');
    }

    private function user(): User
    {
        $user = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function company(): Company
    {
        $plan = new Plan()->setName('Solo')->setPlanId('price_solo')->setPrice(1000);
        $this->em->persist($plan);

        $company = $this->em->find(Company::class, CompanyFactory::createOne(['name' => 'Cabinet Morel'])->getId());
        self::assertInstanceOf(Company::class, $company);
        $this->owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($plan)->setStatus(SubscriptionStatus::ACTIVE)
            ->setStartDate(new DateTimeImmutable('-1 day'))
            ->setEndDate(new DateTimeImmutable('+1 month'));
        $this->em->persist($subscription);
        $this->em->flush();

        return $company;
    }
}
