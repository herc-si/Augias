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
use Augias\SaasBundle\Payment\Stripe\StripePlanSchedule;
use Augias\SaasBundle\Plan\FreePlanAllowance;
use Augias\SaasBundle\Plan\PlanPeriods;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use SolidWorx\Platform\SaasBundle\Integration\PaymentIntegrationInterface;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionProviderInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ConfirmPlanChangeAction extends AbstractController
{
    public function __construct(
        private readonly PlanRepositoryInterface $planRepository,
        private readonly SubscriptionManager $subscriptionManager,
        private readonly SubscriptionProviderInterface $subscriptionProvider,
        private readonly CoveredSubscriptionProvider $coverage,
        private readonly CompanyRepository $companyRepository,
        private readonly CompanySelector $companySelector,
        private readonly FreePlanAllowance $freePlanAllowance,
        private readonly TranslatorInterface $translator,
        private readonly PlanPeriods $periods,
        private readonly StripePlanSchedule $planSchedule,
        private readonly PaymentIntegrationInterface $paymentIntegration,
        private readonly SubscriptionRepositoryInterface $subscriptionRepository,
        #[Autowire(env: 'AUGIAS_SAAS_PAYMENT_PROVIDER')]
        private readonly string $paymentProvider = 'stripe',
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('change_plan', (string) $request->request->get('_token', ''))) {
            $this->addFlash('error', 'saas.flash.invalid_token');

            return $this->redirectToRoute('saas_subscription_change');
        }

        $company = $this->currentCompany();
        $subscription = $this->getSubscription($company);

        if (! $subscription instanceof Subscription) {
            $this->addFlash('error', 'saas.flash.no_subscription');

            return $this->redirectToRoute('saas_subscription_plans');
        }

        $planId = (string) $request->request->get('plan', '');
        $plan = $planId === '' ? null : $this->planRepository->find($planId);

        if (! $plan instanceof Plan || ! $plan->isActive()) {
            $this->addFlash('error', 'saas.flash.invalid_plan');

            return $this->redirectToRoute('saas_subscription_change');
        }

        if ($plan->getPlanId() === $subscription->getPlan()->getPlanId()) {
            // The plan tried, now paid for.
            if (ChangePlanAction::isUnbilledTrial($subscription)) {
                return $this->redirectToRoute('saas_subscription_checkout', [
                    ChoosePlanAction::PENDING_PLAN_QUERY_PARAMETER => $plan->getPlanId(),
                ]);
            }

            return $this->redirectToRoute('billing_index');
        }

        if ($plan->isFree() && $company instanceof Company && ! $this->freePlanAllowance->allows($company)) {
            $this->addFlash('error', 'saas.flash.free_plan_taken');

            return $this->redirectToRoute('saas_subscription_change');
        }

        $isDowngrade = $this->periods->isDowngrade($subscription->getPlan(), $plan);
        $confirmed = $request->request->getBoolean('confirmed');
        // The companies this subscription pays for that the new plan would not.
        $uncovered = $company instanceof Company ? $this->coverage->uncoveredOn($company, $plan) : [];

        // Subscribed during the trial, any change sets what the card will be
        // charged at its end: the customer sees the amount and the date, and
        // agrees to them (Rémi, 01/12/2026).
        $duringTrial = $subscription->getStatus() === SubscriptionStatus::TRIAL && $subscription->isExternallyBilled();

        // A dearer plan on a paid subscription is charged at once, for the
        // rest of the period: the customer sees the amount first (Rémi,
        // 01/12/2026).
        $upgrade = ! $isDowngrade && ! $duringTrial && ! $plan->isFree()
            && $subscription->getStatus() === SubscriptionStatus::ACTIVE && $subscription->isExternallyBilled();

        if (($isDowngrade || $uncovered !== [] || $duringTrial || $upgrade) && ! $confirmed) {
            return $this->render('@AugiasSaas/subscription/_change_confirm.html.twig', [
                'subscription' => $subscription,
                'currentPlan' => $subscription->getPlan(),
                'newPlan' => $plan,
                'uncovered' => $uncovered,
                'duringTrial' => $duringTrial,
                'upgrade' => $upgrade,
                'chargeNow' => $upgrade && $this->paymentProvider === 'stripe' ? $this->planSchedule->immediateCharge($subscription, $plan) : null,
            ]);
        }

        if ($subscription->getStatus() === SubscriptionStatus::ACTIVE && $subscription->isExternallyBilled()) {
            return $this->handleActivePlanChange($subscription, $plan, $isDowngrade);
        }

        // Subscribed during the trial: the subscription exists at Stripe,
        // and a checkout would open a second one, which CheckoutGuard
        // refuses — the button led back to the billing page (app-test,
        // 01/12/2026). Nothing has been paid yet, so the plan changes at
        // once, up or down, with nothing to prorate; the first payment, at
        // the end of the trial, is the new plan's.
        if ($duringTrial) {
            return $this->handleTrialPlanChange($subscription, $plan);
        }

        // From here the subscription is either pending, on a trial, or
        // already active on the free plan — none of which involve the
        // payment provider on the existing record yet. The plan switch
        // is only committed locally for free plans (no LS round-trip);
        // paid plans defer the switch to webhook confirmation.
        if ($plan->isFree()) {
            $this->subscriptionManager->changePlan($subscription, $plan);
            $this->subscriptionManager->activate($subscription);
            $this->addFlash('success', 'saas.flash.plan_changed');

            return $this->redirectToRoute('billing_index');
        }

        return $this->redirectToRoute('saas_subscription_checkout', [
            ChoosePlanAction::PENDING_PLAN_QUERY_PARAMETER => $plan->getPlanId(),
        ]);
    }

    private function handleActivePlanChange(Subscription $subscription, Plan $plan, bool $isDowngrade): Response
    {
        try {
            if ($isDowngrade && $plan->isFree()) {
                $this->subscriptionManager->scheduleDowngrade($subscription, $plan);
                $this->addFlash('success', 'saas.flash.downgrade_scheduled');

                return $this->redirectToRoute('billing_index');
            }

            // A cheaper paid plan, or monthly instead of yearly, waits for
            // the end of the period paid: no credit to account for.
            if ($isDowngrade && $this->paymentProvider === 'stripe') {
                $this->planSchedule->atPeriodEnd($subscription, $plan);
                $this->addFlash('success', 'saas.flash.downgrade_scheduled');

                return $this->redirectToRoute('billing_index');
            }

            $this->subscriptionManager->changeActivePlan($subscription, $plan);
            $this->addFlash('success', 'saas.flash.plan_updated');
        } catch (PaymentIntegrationException $e) {
            $this->addFlash('error', $this->translator->trans(
                'saas.flash.plan_update_failed',
                ['%error%' => $e->getMessage()],
            ));
        }

        return $this->redirectToRoute('billing_index');
    }

    private function handleTrialPlanChange(Subscription $subscription, Plan $plan): Response
    {
        try {
            $this->paymentIntegration->changePlan($subscription, $plan);

            // Not SubscriptionManager::changeActivePlan(): it would mark the
            // subscription active and end the trial here, while Stripe keeps
            // it trialing until its first payment.
            $subscription->setPlan($plan);
            $subscription->setPendingPlan(null);
            $subscription->setPendingPlanChangeAt(null);
            $this->subscriptionRepository->save($subscription);

            $this->addFlash('success', 'saas.flash.plan_updated');
        } catch (PaymentIntegrationException $e) {
            $this->addFlash('error', $this->translator->trans(
                'saas.flash.plan_update_failed',
                ['%error%' => $e->getMessage()],
            ));
        }

        return $this->redirectToRoute('billing_index');
    }

    private function getSubscription(?Company $company): ?Subscription
    {
        return $company instanceof Company ? $this->subscriptionProvider->getSubscriptionFor($company) : null;
    }

    private function currentCompany(): ?Company
    {
        $companyId = $this->companySelector->getCompany();

        return $companyId instanceof Ulid ? $this->companyRepository->find($companyId) : null;
    }
}
