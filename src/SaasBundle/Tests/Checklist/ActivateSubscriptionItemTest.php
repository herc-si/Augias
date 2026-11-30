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

namespace Augias\SaasBundle\Tests\Checklist;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\SaasBundle\Checklist\ActivateSubscriptionItem;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionProviderInterface;
use Symfony\Component\Uid\Ulid;

#[CoversClass(ActivateSubscriptionItem::class)]
#[AllowMockObjectsWithoutExpectations]
final class ActivateSubscriptionItemTest extends TestCase
{
    /**
     * @return iterable<string, array{SubscriptionStatus, string|null, bool}>
     */
    public static function subscriptions(): iterable
    {
        yield 'paid' => [SubscriptionStatus::ACTIVE, 'sub_123', true];
        // A plan taken with a card during the trial: Stripe keeps it "trial"
        // until the trial ends (Rémi, 30/11/2026).
        yield 'plan taken during the trial' => [SubscriptionStatus::TRIAL, 'sub_123', true];
        yield 'trial without a card' => [SubscriptionStatus::TRIAL, null, false];
        yield 'waiting for its first plan' => [SubscriptionStatus::PENDING, null, false];
    }

    #[DataProvider('subscriptions')]
    public function testDoneOnceThePlanIsPaidForOrWillBe(SubscriptionStatus $status, ?string $stripeId, bool $done): void
    {
        $company = new Company();
        $subscription = new Subscription()->setStatus($status)->setSubscriptionId($stripeId);

        // Final, and switching company touches Doctrine's filters: the
        // company is set as switching would leave it.
        $selector = new CompanySelector($this->createStub(ManagerRegistry::class));
        new ReflectionProperty(CompanySelector::class, 'companyId')->setValue($selector, new Ulid());
        $companies = $this->createStub(CompanyRepository::class);
        $companies->method('find')->willReturn($company);
        $provider = $this->createStub(SubscriptionProviderInterface::class);
        $provider->method('getSubscriptionFor')->willReturn($subscription);

        self::assertSame($done, new ActivateSubscriptionItem($provider, $selector, $companies)->isComplete());
    }
}
