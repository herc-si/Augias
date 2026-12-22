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
use Augias\CoreBundle\Entity\CompanyCoverage;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Feature\Feature;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Security\RoutePermissionMap;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;
use function array_filter;
use function array_keys;
use function array_values;
use function md5;
use function preg_match;

/**
 * An invited accountant could choose the company's plan, and so what its owner
 * pays (recette, 22/12/2026): the subscription pages were in no role's map.
 */
#[CoversClass(RoutePermissionMap::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class SubscriptionIsTheOwnersTest extends WebTestCase
{
    use DoctrineTestTrait;

    private const array MANAGED = [
        ['GET', '/billing/subscription/plans'],
        ['GET', '/billing/subscription/change'],
        ['GET', '/billing/subscription/activate'],
        ['GET', '/billing/subscription/payment-method'],
        ['GET', '/billing/subscription/cancel'],
        ['POST', '/billing/subscription/plans/choose'],
        ['POST', '/billing/subscription/change/confirm'],
        ['POST', '/billing/subscription/cancel-downgrade'],
        ['POST', '/billing/subscription/resume'],
        ['POST', '/billing/subscription/abandon'],
        ['POST', '/billing/subscription/cover'],
    ];

    private KernelBrowser $browser;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testEverySubscriptionPageSaysWhoMayOpenIt(): void
    {
        $map = new RoutePermissionMap();
        $routes = array_keys(self::getContainer()->get(RouterInterface::class)->getRouteCollection()->all());

        self::assertSame([], array_values(array_filter(
            $routes,
            static fn (string $route): bool => 1 === preg_match('/^(saas_|billing_)/', $route) && ! $map->isMapped($route),
        )), 'Add these routes to RoutePermissionMap::ROUTES.');
    }

    #[TestWith([CompanyRole::Admin])]
    #[TestWith([CompanyRole::Billing])]
    #[TestWith([CompanyRole::Accountant])]
    public function testAnotherMemberSeesThePlanAndCannotTouchIt(CompanyRole $role): void
    {
        $this->open($this->company('Menuiserie Paul', SubscriptionStatus::ACTIVE), $role);

        $this->browser->request('GET', '/billing/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="subscription-owner-only"]');
        self::assertSelectorNotExists('a[href^="/billing/subscription/"], form[action^="/billing/subscription/"]');

        foreach (self::MANAGED as [$method, $url]) {
            $this->browser->request($method, $url);
            self::assertResponseStatusCodeSame(403, $method . ' ' . $url);
        }
    }

    public function testTheOwnerStillManagesIt(): void
    {
        $this->open($this->company('Menuiserie Paul', SubscriptionStatus::ACTIVE), CompanyRole::Owner);

        $this->browser->request('GET', '/billing/');
        self::assertSelectorNotExists('[data-test="subscription-owner-only"]');
        $this->browser->request('GET', '/billing/subscription/change');
        self::assertResponseIsSuccessful();
    }

    /**
     * A company without a plan shows its members the plans to choose from,
     * whatever page they open: only the owner is offered them.
     */
    #[TestWith([SubscriptionStatus::PENDING])]
    #[TestWith([SubscriptionStatus::EXPIRED])]
    public function testAMemberOfACompanyWithoutAPlanIsSentToTheOwner(SubscriptionStatus $status): void
    {
        $this->open($this->company('Menuiserie Paul', $status), CompanyRole::Accountant);

        $this->browser->request('GET', '/invoices/');

        self::assertSelectorExists('[data-test="subscription-owner-only"]');
        self::assertSelectorNotExists('a[href^="/billing/subscription/"], form[action^="/billing/subscription/"]');
    }

    /**
     * The agency plan: an accountant owns the companies it runs and invites
     * their managers, who work in them on the agency's subscription.
     */
    public function testAManagerInvitedByAnAgencyWorksOnTheAgencysPlan(): void
    {
        $agency = $this->company('Cabinet Martin', SubscriptionStatus::ACTIVE, 5);
        $managed = $this->company('Menuiserie Paul', SubscriptionStatus::PENDING);
        $this->em->persist(new CompanyCoverage($managed, $agency, new DateTimeImmutable()));
        $this->em->flush();

        $this->open($managed, CompanyRole::Admin);

        $this->browser->request('GET', '/invoices/');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="subscription-owner-only"]');

        $this->browser->request('GET', '/billing/');
        self::assertSelectorTextContains('body', 'Cabinet Martin');

        // Nothing of its own to manage: sent back to that page.
        $this->browser->request('GET', '/billing/subscription/change');
        self::assertResponseRedirects('/billing/');
    }

    private function open(Company $company, CompanyRole $role): void
    {
        $user = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);
        $user->addCompany($company, $role);
        $this->em->flush();

        $browser = self::getContainer()->get('test.client');
        self::assertInstanceOf(KernelBrowser::class, $browser);
        $browser->disableReboot();
        self::getClient($browser);
        $this->browser = $browser;
        $this->browser->loginUser($user);
        $this->browser->request('GET', '/select-company/' . $company->getId());
    }

    private function company(string $name, SubscriptionStatus $status, int $companies = 1): Company
    {
        $plan = new Plan()->setName($name)->setPlanId('price_' . md5($name))->setPrice(1000);
        $this->em->persist($plan);

        if ($companies > 1) {
            $this->em->persist(new PlanFeature()->setPlan($plan)->setFeatureKey(Feature::Companies->value)->setType(FeatureType::INTEGER)->setValue($companies));
        }

        $company = CompanyFactory::createOne(['name' => $name]);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($plan)->setStatus($status)
            ->setStartDate(new DateTimeImmutable('-2 months'))
            ->setEndDate(new DateTimeImmutable(SubscriptionStatus::EXPIRED === $status ? '-1 day' : '+1 month'));
        $this->em->persist($subscription);
        $this->em->flush();

        return $company;
    }
}
