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

namespace Augias\SaasBundle\CustomPlan;

use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Feature\Feature;
use Augias\SaasBundle\Payment\RemotePlanSync;
use Augias\SaasBundle\Payment\Stripe\StripeApi;
use Augias\SaasBundle\Payment\Stripe\StripeIntegration;
use Augias\SaasBundle\Payment\Stripe\StripePlanSchedule;
use Augias\SaasBundle\Plan\PlanPeriods;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Entity\SubscriptionLog;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionLogType;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use SolidWorx\Platform\SaasBundle\Feature\PlanFeatureManager;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use function count;
use function in_array;
use function is_int;
use function is_string;
use function sprintf;

/**
 * Gives a company a plan made to measure: more companies than any plan on
 * sale covers, at a price agreed with it. An accounting firm, mostly.
 *
 * By hand it took a price at Stripe, an import, every right set again and the
 * subscription changed, for two figures (Rémi, 22/12/2026). Here:
 *
 * - the plan has the rights of the one on sale that covers the most
 *   companies, and its own number of them. It is never on sale;
 * - the room is there at once, the new price is charged from the next
 *   payment. Nothing is prorated: no charge now, no credit;
 * - a plan already made for the same number and price is used again.
 *
 * Refused where it would mean nothing or fight the billing: a company Stripe
 * does not bill, one another company pays for, a cancelled subscription, one
 * billed yearly (the price here is monthly), and fewer companies than those
 * already covered.
 *
 * @see \Augias\SaasBundle\Tests\Functional\CustomPlanTest
 */
// Public: the operator console, which is not part of Augias, calls it.
#[Autoconfigure(public: true)]
final readonly class CustomPlanApplier
{
    public const int MAXIMUM_COMPANIES = 1000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CoveredSubscriptionProvider $coverage,
        private PlanPeriods $periods,
        private PlanFeatureManager $features,
        private StripeApi $api,
        private StripePlanSchedule $schedules,
        private RemotePlanSync $planSync,
    ) {
    }

    /**
     * What applying these terms would change, without changing anything.
     *
     * @param int $price cents a month
     *
     * @throws CustomPlanRefused
     */
    public function preview(Company $company, int $companies, int $price): CustomPlanChange
    {
        return $this->check($company, $companies, $price)[0];
    }

    /**
     * @param int $price cents a month
     *
     * @throws CustomPlanRefused
     */
    public function apply(Company $company, int $companies, int $price, string $operator): CustomPlanChange
    {
        [$change, $subscription, $remote] = $this->check($company, $companies, $price);

        try {
            // Known here before Stripe bills it, or the webhook would name a
            // plan Augias has never heard of.
            $plan = $this->plan($companies, $price);

            // A cheaper plan waiting for the end of the period would undo this one.
            $this->schedules->release($remote);
            $this->api->post('subscriptions/' . $subscription->getSubscriptionId(), [
                'items' => [['id' => (string) $remote['items']['data'][0]['id'], 'price' => $plan->getPlanId()]],
                'proration_behavior' => 'none',
            ]);
        } catch (PaymentIntegrationException $e) {
            throw new CustomPlanRefused(CustomPlanRefused::STRIPE, previous: $e);
        }

        // Without waiting for the webhook, which says the same.
        $subscription->setPendingPlan(null);
        $subscription->setPendingPlanChangeAt(null);
        $this->planSync->apply($subscription, $plan->getPlanId());

        $log = new SubscriptionLog()
            ->setType(SubscriptionLogType::ACTIVATED)
            ->setComment(sprintf(
                'Plan made to measure by %s: %s → %s, %d companies, %s a month from %s',
                $operator,
                $change->previousPlan,
                $plan->getName(),
                $companies,
                sprintf('%d.%02d', intdiv($price, 100), $price % 100),
                $change->chargedFrom->format('Y-m-d'),
            ));
        $subscription->addLog($log);
        $this->entityManager->persist($log);
        $this->entityManager->flush();

        return $change;
    }

    /**
     * @return array{CustomPlanChange, Subscription, array<string, mixed>} the change, the subscription, and what Stripe holds of it
     */
    private function check(Company $company, int $companies, int $price): array
    {
        if ($companies < 2 || $companies > self::MAXIMUM_COMPANIES) {
            throw new CustomPlanRefused(CustomPlanRefused::COMPANIES);
        }

        if ($price < 1) {
            throw new CustomPlanRefused(CustomPlanRefused::PRICE);
        }

        if ($this->coverage->hostOf($company) instanceof Company) {
            throw new CustomPlanRefused(CustomPlanRefused::COVERED);
        }

        $subscription = $this->entityManager->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]);

        if (! $subscription instanceof Subscription || ! $subscription->isExternallyBilled()) {
            throw new CustomPlanRefused(CustomPlanRefused::NOT_BILLED);
        }

        if ($subscription->getStatus() === SubscriptionStatus::CANCELLED) {
            throw new CustomPlanRefused(CustomPlanRefused::CANCELLED);
        }

        if (! in_array($subscription->getStatus(), [SubscriptionStatus::ACTIVE, SubscriptionStatus::TRIAL], true)) {
            throw new CustomPlanRefused(CustomPlanRefused::NOT_BILLED);
        }

        $current = $subscription->getPlan();

        if ($this->periods->isAnnual($current)) {
            throw new CustomPlanRefused(CustomPlanRefused::YEARLY);
        }

        $allowance = $this->coverage->allowance($current);

        if ($allowance === $companies && $current->getPrice() === $price) {
            throw new CustomPlanRefused(CustomPlanRefused::SAME);
        }

        $used = count($this->coverage->coveredBy($company)) + 1;

        if ($companies < $used) {
            throw new CustomPlanRefused(CustomPlanRefused::TOO_FEW);
        }

        try {
            $remote = $this->api->get('subscriptions/' . $subscription->getSubscriptionId());
        } catch (PaymentIntegrationException $e) {
            throw new CustomPlanRefused(CustomPlanRefused::STRIPE, previous: $e);
        }

        if (($remote['cancel_at_period_end'] ?? false) === true || ($remote['cancel_at'] ?? null) !== null) {
            throw new CustomPlanRefused(CustomPlanRefused::CANCELLED);
        }

        if (! in_array($remote['status'] ?? null, ['active', 'trialing'], true) || ! is_string($remote['items']['data'][0]['id'] ?? null)) {
            throw new CustomPlanRefused(CustomPlanRefused::NOT_BILLED);
        }

        $trialEnd = $remote['trial_end'] ?? null;

        return [
            new CustomPlanChange(
                company: $company,
                previousPlan: $current->getName(),
                previousPrice: $current->getPrice(),
                previousCompanies: $allowance,
                price: $price,
                companies: $companies,
                used: $used,
                // Time offered is a trial at Stripe: the next payment is its end.
                chargedFrom: $remote['status'] === 'trialing' && is_int($trialEnd)
                    ? StripeIntegration::fromTimestamp($trialEnd)
                    : StripeIntegration::periodEnd($remote),
            ),
            $subscription,
            $remote,
        ];
    }

    private function plan(int $companies, int $price): Plan
    {
        $model = $this->model();
        $name = sprintf('%s %d sociétés', $model->getName(), $companies);

        $made = $this->entityManager->getRepository(Plan::class)->findOneBy(['name' => $name, 'price' => $price, 'active' => false]);

        if ($made instanceof Plan && $this->coverage->allowance($made) === $companies && ! $this->periods->isAnnual($made)) {
            return $made;
        }

        $remote = $this->api->post('prices', [
            'currency' => 'eur',
            'unit_amount' => $price,
            'recurring' => ['interval' => 'month'],
            'product_data' => ['name' => $name],
        ]);

        if (! is_string($remote['id'] ?? null)) {
            throw new PaymentIntegrationException('Stripe returned no price for a plan made to measure.');
        }

        $plan = new Plan()
            ->setName($name)
            ->setDescription($model->getDescription())
            ->setPlanId($remote['id'])
            ->setPrice($price)
            ->setActive(false);
        $this->entityManager->persist($plan);
        $this->entityManager->flush();

        foreach ($model->getFeatures() as $feature) {
            $this->features->setFeature($plan, $feature->getFeatureKey(), $feature->getValue());
        }

        $this->features->setFeature($plan, Feature::Companies->value, $companies);

        return $plan;
    }

    /**
     * The plan on sale that covers the most companies: what the customer
     * bought before asking for more.
     */
    private function model(): Plan
    {
        $model = null;
        $most = 1;

        foreach ($this->entityManager->getRepository(Plan::class)->findBy(['active' => true]) as $plan) {
            $allowance = $this->coverage->allowance($plan);

            if ($allowance > $most && ! $this->periods->isAnnual($plan)) {
                $model = $plan;
                $most = $allowance;
            }
        }

        return $model ?? throw new CustomPlanRefused(CustomPlanRefused::NO_MODEL);
    }
}
