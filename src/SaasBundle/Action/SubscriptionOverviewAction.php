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

namespace Augias\SaasBundle\Action;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\SaasBundle\Gift\GiftedTimes;
use Augias\SaasBundle\Plan\PlanPeriods;
use Augias\SaasBundle\Subscription\ClientsOnlySwitch;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Carbon\CarbonImmutable;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionProviderInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;

final class SubscriptionOverviewAction extends AbstractController
{
    public function __construct(
        private readonly SubscriptionProviderInterface $subscriptionProvider,
        private readonly CoveredSubscriptionProvider $coverage,
        private readonly PlanPeriods $periods,
        private readonly CompanyRepository $companyRepository,
        private readonly CompanySelector $companySelector,
        private readonly GiftedTimes $giftedTimes,
        private readonly ClientsOnlySwitch $clientsOnly,
    ) {
    }

    public function __invoke(): Response
    {
        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            return $this->redirectToRoute('saas_subscription_plans');
        }

        $company = $this->companyRepository->find($companyId);

        if ($company === null) {
            return $this->redirectToRoute('saas_subscription_plans');
        }

        $subscription = $this->subscriptionProvider->getSubscriptionFor($company);

        if (! $subscription instanceof Subscription) {
            return $this->redirectToRoute('saas_subscription_plans');
        }

        $user = $this->getUser();
        $isOwner = $user instanceof User && CompanyRole::Owner === $user->getMembership($company)?->getRole();
        $ownSubscription = $subscription->getSubscriber() instanceof Company && $subscription->getSubscriber()->getId()->equals($company->getId());

        return $this->render('@AugiasSaas/subscription/overview.html.twig', [
            'subscription' => $subscription,
            'plan' => $subscription->getPlan(),
            // Subscribed during the trial: Stripe bills at its end. A
            // subscription, not a trial, whatever its status says.
            'isTrial' => $subscription->getStatus() === SubscriptionStatus::TRIAL && ! $subscription->isExternallyBilled(),
            'firstPaymentOn' => $subscription->getStatus() === SubscriptionStatus::TRIAL && $subscription->isExternallyBilled() ? $subscription->getEndDate() : null,
            'isFree' => $subscription->getPlan()->isFree(),
            'isPastDue' => $subscription->getStatus() === SubscriptionStatus::PAST_DUE,
            'isPaused' => $subscription->getStatus() === SubscriptionStatus::PAUSED,
            'hasExternalBilling' => $subscription->isExternallyBilled(),
            'trialDaysRemaining' => $this->trialDaysRemaining($subscription),
            // Paid for by another company's subscription, managed from there.
            'coveredBy' => $this->coverage->hostOf($company),
            // Its cover ends then, for its owner to take a plan.
            'coverEndsOn' => $this->coverage->worksUntil($company),
            // Or the companies this one's subscription pays for, its own aside.
            'coveredCompanies' => $this->coverage->coveredBy($company),
            'placesTaken' => $this->coverage->placesTaken($company),
            // The owner may keep the company for its clients' sake alone.
            'canStopManaging' => $isOwner && $ownSubscription && $this->clientsOnly->canStopManaging($company),
            'clientsOnly' => $company->isClientsOnly(),
            'companyAllowance' => $this->coverage->allowance($subscription->getPlan()),
            // A monthly subscriber whose offer has a yearly price: what it saves.
            'yearlyOffer' => $this->yearlyOffer($subscription),
            // Days, weeks or months offered, and why.
            'giftedTimes' => $this->giftedTimes->of($company),
            // Ending it, or calling the end off, is the owner's: the terms
            // promise it from the account (art. 8). Its own subscription
            // only, never the one of a company covering it.
            'canCancel' => $isOwner && $ownSubscription && CancelSubscriptionAction::canBeCancelled($subscription),
            'canResume' => $ownSubscription && ResumeSubscriptionAction::canBeResumed($subscription),
            'isOwner' => $isOwner,
        ]);
    }

    /**
     * @return array{plan: Plan, saving: int}|null
     */
    private function yearlyOffer(Subscription $subscription): ?array
    {
        $plan = $subscription->getPlan();
        $annual = $this->periods->annualOf($plan);

        if (! $annual instanceof Plan || $this->periods->isAnnual($plan) || ! $subscription->isExternallyBilled()) {
            return null;
        }

        $saving = $this->periods->yearlySaving($plan, $annual);

        return $saving > 0 ? ['plan' => $annual, 'saving' => $saving] : null;
    }

    private function trialDaysRemaining(Subscription $subscription): ?int
    {
        if ($subscription->getStatus() !== SubscriptionStatus::TRIAL) {
            return null;
        }

        $now = CarbonImmutable::now('UTC');
        $end = CarbonImmutable::instance($subscription->getEndDate());

        if ($end <= $now) {
            return 0;
        }

        return max(0, (int) $now->diffInDays($end, false));
    }
}
