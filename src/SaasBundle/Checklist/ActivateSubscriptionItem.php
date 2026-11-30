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

namespace Augias\SaasBundle\Checklist;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\DashboardBundle\Checklist\ChecklistItemInterface;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionProviderInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ActivateSubscriptionItem implements ChecklistItemInterface
{
    public function __construct(
        private SubscriptionProviderInterface $subscriptionProvider,
        private CompanySelector $companySelector,
        private CompanyRepository $companyRepository,
    ) {
    }

    public function getName(): string
    {
        return 'dashboard.checklist.activate_subscription.name';
    }

    public function getDescription(): string
    {
        return 'dashboard.checklist.activate_subscription.description';
    }

    public function getIcon(): string
    {
        return 'tabler:credit-card';
    }

    public function getRoute(): string
    {
        return 'saas_subscription_checkout';
    }

    public function getPriority(): int
    {
        return -1000; // Lowest priority - should appear last
    }

    public function active(): bool
    {
        return true;
    }

    public function isComplete(): bool
    {
        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            return false;
        }

        $company = $this->companyRepository->find($companyId);

        if (! $company instanceof Company) {
            return false;
        }

        $subscription = $this->subscriptionProvider->getSubscriptionFor($company);

        if (! $subscription instanceof Subscription) {
            return false;
        }

        // Done once it is paid for, or will be: a plan taken with a card during
        // the trial stays "trial" at Stripe until the trial ends, and asking
        // for it again looked like the subscription had not gone through
        // (Rémi, 30/11/2026). A trial without a card is still to activate.
        return $subscription->getStatus() === SubscriptionStatus::ACTIVE
            || ($subscription->getStatus() === SubscriptionStatus::TRIAL && $subscription->isExternallyBilled());
    }
}
