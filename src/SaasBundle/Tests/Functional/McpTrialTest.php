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
use Augias\McpBundle\Action\Authorize;
use Augias\McpBundle\Security\ReachableCompanies;
use Augias\SaasBundle\Feature\Feature;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Linking an assistant takes a paid subscription. A customer on trial was told
 * to move to the plan they were already on (trial round of 30/12/2026).
 */
#[CoversClass(Authorize::class)]
#[CoversClass(ReachableCompanies::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class McpTrialTest extends WebTestCase
{
    use DoctrineTestTrait;

    private const string PAID_ONLY = 'it opens with a paid subscription';

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testATrialIsToldToSubscribe(): void
    {
        $page = $this->authorize(planHasMcp: true);

        self::assertStringContainsString(self::PAID_ONLY, $page);
        self::assertStringNotContainsString('Your current plan does not include MCP access', $page);
        self::assertStringNotContainsString('Upgrade to', $page);
    }

    public function testAPlanWithoutItIsStillToldToChange(): void
    {
        $page = $this->authorize(planHasMcp: false);

        self::assertStringContainsString('Your current plan does not include MCP access', $page);
        self::assertStringNotContainsString(self::PAID_ONLY, $page);
    }

    private function authorize(bool $planHasMcp): string
    {
        self::ensureKernelShutdown();
        $browser = self::createClient();
        $browser->disableReboot();

        // The entities set up here must be those of this kernel.
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $plan = new Plan()->setName('Starter')->setPlanId('price_starter_month')->setPrice(300);
        $this->em->persist($plan);
        $this->em->persist(new PlanFeature()->setPlan($plan)->setFeatureKey(Feature::McpAccess->value)->setType(FeatureType::BOOLEAN)->setValue($planHasMcp));

        $company = $this->em->find(Company::class, CompanyFactory::createOne()->getId());
        self::assertInstanceOf(Company::class, $company);
        $owner = $this->em->find(User::class, UserFactory::new()->withAuthenticatorApp()->create(['companies' => []])->getId());
        self::assertInstanceOf(User::class, $owner);
        $owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($plan)->setStatus(SubscriptionStatus::TRIAL)
            ->setStartDate(new DateTimeImmutable('-1 day'))
            ->setEndDate(new DateTimeImmutable('+1 month'));
        $this->em->persist($subscription);
        $this->em->flush();

        $browser->loginUser($owner);
        $browser->request('GET', '/select-company/' . $company->getId());
        $page = $browser->request('GET', '/oauth/authorize');
        self::assertResponseStatusCodeSame(403);

        return $page->text();
    }
}
