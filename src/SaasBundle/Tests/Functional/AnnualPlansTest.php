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

use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Feature\Feature;
use Augias\SaasBundle\Plan\PlanPeriods;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;
use function str_contains;

/**
 * One offer, two periods: Solo at 9 € a month or 100 € a year. The customer
 * sees one Solo card with a monthly/yearly switch, in the currency the service
 * sells in, and a change between periods is weighed as one.
 */
#[Group('functional')]
#[Group('saas-kernel')]
final class AnnualPlansTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    private Plan $soloMonthly;

    private Plan $soloYearly;

    private Plan $business;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testThePricingPageShowsOneOfferWithTwoPeriodsInEuros(): void
    {
        $owner = $this->ownerOnPending();

        $browser = $this->browser()
            ->actingAs($owner)
            ->visit('/billing/subscription/plans')
            ->assertSuccessful()
            ->assertSee('Monthly')
            ->assertSee('Yearly')
            ->assertSee('EUR')
            ->assertNotSee('USD');

        // One Solo card, not two.
        self::assertCount(1, $browser->crawler()->filter('.plan-card h2')->reduce(static fn ($node): bool => 'Solo' === trim($node->text())));
        self::assertSame($this->soloMonthly->getPlanId(), $this->choiceFor($browser, 'Solo'));

        $browser
            ->visit('/billing/subscription/plans?period=year')
            ->assertSuccessful()
            ->assertSee('/year')
            ->assertSee('8.33')
            ->assertSee('save');

        self::assertSame($this->soloYearly->getPlanId(), $this->choiceFor($browser, 'Solo'));
        // An offer with no yearly price keeps showing its monthly one.
        self::assertSame($this->business->getPlanId(), $this->choiceFor($browser, 'Business'));
    }

    /**
     * No plan on sale covers an accounting firm's twelve companies: the page
     * says one can be made for it, and says so only when it is true.
     */
    #[TestWith([1, false])]
    #[TestWith([5, true])]
    #[TestWith([-1, false])]
    public function testAPlanMadeToMeasureIsOfferedBeyondTheLargestOne(int $companies, bool $offered): void
    {
        $owner = $this->ownerOnPending();
        $this->em->persist(new PlanFeature()->setPlan($this->business)->setFeatureKey(Feature::Companies->value)->setType(FeatureType::INTEGER)->setValue($companies));
        $this->em->flush();

        $browser = $this->browser()->actingAs($owner)->visit('/billing/subscription/plans')->assertSuccessful();

        if ($offered) {
            $browser->assertSeeIn('[data-test="more-companies"]', 'more than 5 companies');
        } else {
            $browser->assertNotSeeElement('[data-test="more-companies"]');
        }
    }

    /**
     * PDFs are read by the assistant: a plan reads them when it has questions
     * for it, as Solo does and Découverte does not (Rémi, 09/12/2026).
     */
    public function testAPlanReadsPdfsWhenItHasQuestionsForTheAssistant(): void
    {
        $owner = $this->ownerOnPending();
        $this->em->persist(new PlanFeature()->setPlan($this->soloMonthly)->setFeatureKey(Feature::AssistantQuestionsPerMonth->value)->setType(FeatureType::INTEGER)->setValue(200));
        $this->em->persist(new PlanFeature()->setPlan($this->business)->setFeatureKey(Feature::AssistantQuestionsPerMonth->value)->setType(FeatureType::INTEGER)->setValue(0));
        $this->em->flush();

        $browser = $this->browser()
            ->actingAs($owner)
            ->visit('/billing/subscription/plans')
            ->assertSuccessful();

        $card = static fn (string $offer) => $browser->crawler()->filter('.plan-card')->reduce(static fn ($node): bool => $offer === trim($node->filter('h2')->text()));

        self::assertCount(1, $card('Solo')->filter('li strong')->reduce(static fn ($node): bool => str_contains($node->text(), 'PDF invoices')));
        self::assertCount(0, $card('Business')->filter('li strong')->reduce(static fn ($node): bool => str_contains($node->text(), 'PDF invoices')));
        self::assertCount(1, $card('Business')->filter('li .text-subtle')->reduce(static fn ($node): bool => str_contains($node->text(), 'PDF invoices')));
    }

    public function testAChangeBetweenPeriodsIsWeighedAsOne(): void
    {
        $this->plans();
        $periods = $this->periods();

        self::assertTrue($periods->isAnnual($this->soloYearly));
        self::assertFalse($periods->isAnnual($this->soloMonthly));
        self::assertSame(833, $periods->monthlyEquivalent($this->soloYearly));
        self::assertSame(800, $periods->yearlySaving($this->soloMonthly, $this->soloYearly));

        self::assertFalse($periods->isDowngrade($this->soloMonthly, $this->soloYearly), 'Going yearly pays a year now: a step up.');
        self::assertTrue($periods->isDowngrade($this->soloYearly, $this->soloMonthly), 'Going monthly waits for the end of the year paid for.');
        self::assertFalse($periods->isDowngrade($this->soloYearly, $this->business), 'Business costs more each month than a year of Solo.');
        self::assertTrue($periods->isDowngrade($this->business, $this->soloYearly));
        self::assertSame([$this->soloMonthly, $this->business], $periods->offers([$this->soloMonthly, $this->soloYearly, $this->business]));
    }

    public function testTheChangePageOpensOnThePeriodTheCompanyIsBilledOn(): void
    {
        $owner = $this->ownerOnPending();
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $owner->getCompanies()->first()]);
        self::assertInstanceOf(Subscription::class, $subscription);
        $subscription->setPlan($this->em->find(Plan::class, $this->soloYearly->getId()))->setStatus(SubscriptionStatus::ACTIVE);
        $this->em->flush();

        $browser = $this->browser()
            ->actingAs($owner)
            ->visit('/billing/subscription/change')
            ->assertSuccessful()
            ->assertSee('/year');

        self::assertCount(1, $browser->crawler()->filter('.plan-card-current'));
    }

    public function testTheYearlySavingIsShownToTheOneWhoCanTakeIt(): void
    {
        $owner = $this->ownerOnPending();
        $company = $owner->getCompanies()->first();
        self::assertInstanceOf(Company::class, $company);
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]);
        self::assertInstanceOf(Subscription::class, $subscription);
        $subscription->setStatus(SubscriptionStatus::ACTIVE)->setSubscriptionId('sub_monthly');

        $admin = $this->em->find(User::class, UserFactory::new()->withAuthenticatorApp()->create(['companies' => []])->getId());
        self::assertInstanceOf(User::class, $admin);
        $admin->addCompany($company, CompanyRole::Admin);
        $this->em->flush();

        $this->browser()->actingAs($owner)->visit('/billing/')->assertSuccessful()->assertSee('a year.');
        $this->browser()->actingAs($admin)->visit('/billing/')->assertSuccessful()->assertNotSee('a year.');
    }

    /**
     * The plan tried was not paid for: it can be chosen like any other, on
     * either period. Only the yearly one could be picked (Rémi, 26/11/2026).
     */
    public function testThePlanOfAnUnpaidTrialCanBeSubscribedTo(): void
    {
        $owner = $this->ownerOnPending();
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $owner->getCompanies()->first()]);
        self::assertInstanceOf(Subscription::class, $subscription);
        $subscription->setStatus(SubscriptionStatus::TRIAL);
        $this->em->flush();

        $browser = $this->browser()
            ->actingAs($owner)
            ->interceptRedirects()
            ->visit('/billing/subscription/change')
            ->assertSuccessful();

        self::assertCount(0, $browser->crawler()->filter('.plan-card-current'));
        self::assertSame('price_solo_month', $this->choiceFor($browser, 'Solo'));

        $browser
            ->click('form:has(input[value=price_solo_month]) button[type=submit]')
            // On to the checkout of that plan (by the SIREN step, none on file here).
            ->assertRedirectedTo('/electronic-invoicing/setup?next=/billing/subscription/activate?plan=price_solo_month');
    }

    private function choiceFor(\Zenstruck\Browser\KernelBrowser $browser, string $offer): string
    {
        $card = $browser->crawler()->filter('.plan-card')->reduce(static fn ($node): bool => $offer === trim($node->filter('h2')->text()));

        return (string) $card->filter('input[name=plan]')->attr('value');
    }

    private function periods(): PlanPeriods
    {
        // Only the SaaS kernel has it; PHPStan reads the self-hosted container.
        // @phpstan-ignore symfonyContainer.serviceNotFound
        return self::getContainer()->get(PlanPeriods::class);
    }

    private function plans(): void
    {
        $free = new Plan()->setName('Free')->setPlanId('0')->setPrice(0);
        $this->soloMonthly = new Plan()->setName('Solo')->setPlanId('price_solo_month')->setPrice(900);
        $this->soloYearly = new Plan()->setName('Solo')->setPlanId('price_solo_year')->setPrice(10000);
        $this->business = new Plan()->setName('Business')->setPlanId('price_business_month')->setPrice(1900);

        foreach ([$free, $this->soloMonthly, $this->soloYearly, $this->business] as $plan) {
            $this->em->persist($plan);
        }

        $this->em->flush();
        $this->periods()->link($this->soloMonthly, $this->soloYearly);
    }

    private function ownerOnPending(): User
    {
        $this->plans();

        $company = CompanyFactory::createOne(['name' => 'Shop']);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);

        $owner = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $owner = $this->em->find(User::class, $owner->getId());
        self::assertInstanceOf(User::class, $owner);
        $owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription
            ->setPlan($this->em->find(Plan::class, $this->soloMonthly->getId()))
            ->setStatus(SubscriptionStatus::PENDING)
            ->setStartDate(new DateTimeImmutable('-1 day'))
            ->setEndDate(new DateTimeImmutable('+1 month'));
        $this->em->persist($subscription);
        $this->em->flush();

        return $owner;
    }
}
