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

namespace Augias\SaasBundle\Payment\Stripe;

use DateTimeImmutable;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use function is_array;
use function is_int;
use function is_string;
use function sprintf;

/**
 * A move to a cheaper plan, or from yearly to monthly, waits for the end of
 * the period already paid (Rémi, 01/12/2026). Done at once, Stripe credited
 * the unused part to the customer's balance: an invoice of zero that HERC SI
 * never issued, then a renewal paid less than the plan's price with no credit
 * note anywhere. Deferred, there is no credit, and every invoice is the
 * plan's full price.
 *
 * Stripe's subscription schedule does it: the current price until the end of
 * the period, then the new one for a period, after which the schedule lets
 * the subscription go on by itself. The change reaches Augias as any other,
 * through customer.subscription.updated (StripeSubscriptionSync).
 *
 * @see \Augias\SaasBundle\Tests\Payment\Stripe\StripePlanScheduleTest
 */
final readonly class StripePlanSchedule
{
    public function __construct(
        private StripeApi $api,
        private SubscriptionRepositoryInterface $subscriptions,
    ) {
    }

    /**
     * @return DateTimeImmutable when the new plan takes over
     */
    public function atPeriodEnd(Subscription $subscription, Plan $plan): DateTimeImmutable
    {
        $subscriptionId = $this->subscriptionId($subscription);
        $remote = $this->api->get('subscriptions/' . $subscriptionId);
        $price = $remote['items']['data'][0]['price']['id'] ?? null;

        if (! is_string($price)) {
            throw new PaymentIntegrationException(sprintf('Stripe subscription "%s" has no price to keep until the end of the period.', $subscriptionId));
        }

        // A change already waiting is replaced by this one.
        $this->release($remote);

        $schedule = $this->api->post('subscription_schedules', ['from_subscription' => $subscriptionId]);
        $current = $schedule['phases'][0] ?? [];
        $start = $current['start_date'] ?? null;
        $end = $current['end_date'] ?? null;

        if (! is_string($schedule['id'] ?? null) || ! is_int($start) || ! is_int($end)) {
            throw new PaymentIntegrationException(sprintf('Stripe returned no current phase for the schedule of "%s".', $subscriptionId));
        }

        $currentPhase = [
            'items' => [['price' => $price, 'quantity' => 1]],
            'start_date' => $start,
            'end_date' => $end,
            'proration_behavior' => 'none',
        ];

        // Stripe unsets what an update leaves out: free time given by
        // pushing the next charge (StripeFreeTime) must stay.
        if (is_int($current['trial_end'] ?? null)) {
            $currentPhase['trial_end'] = $current['trial_end'];
        }

        if (is_array($current['metadata'] ?? null) && $current['metadata'] !== []) {
            $currentPhase['metadata'] = $current['metadata'];
        }

        $this->api->post('subscription_schedules/' . $schedule['id'], [
            'end_behavior' => 'release',
            'phases' => [
                $currentPhase,
                [
                    'items' => [['price' => $plan->getPlanId(), 'quantity' => 1]],
                    'iterations' => 1,
                    'proration_behavior' => 'none',
                ],
            ],
        ]);

        $changesAt = StripeIntegration::fromTimestamp($end);

        $subscription->setPendingPlan($plan);
        $subscription->setPendingPlanChangeAt($changesAt);
        $this->subscriptions->save($subscription);

        return $changesAt;
    }

    /**
     * What moving to a dearer plan charges at once: the rest of the period
     * on the new plan, less the unused part of the current one, as Stripe
     * will bill it (`always_invoice`). Null when Stripe cannot say: the
     * confirmation then explains the proration without a figure.
     */
    public function immediateCharge(Subscription $subscription, Plan $plan): ?int
    {
        try {
            $subscriptionId = $this->subscriptionId($subscription);
            $remote = $this->api->get('subscriptions/' . $subscriptionId);
            $item = $remote['items']['data'][0]['id'] ?? null;

            if (! is_string($item)) {
                return null;
            }

            $preview = $this->api->get('invoices/upcoming', [
                'subscription' => $subscriptionId,
                'subscription_items' => [['id' => $item, 'price' => $plan->getPlanId()]],
                'subscription_proration_behavior' => 'always_invoice',
            ]);
        } catch (PaymentIntegrationException) {
            return null;
        }

        return is_int($preview['amount_due'] ?? null) ? $preview['amount_due'] : null;
    }

    /**
     * The customer changed their mind: the current plan simply goes on.
     */
    public function cancel(Subscription $subscription): void
    {
        $this->release($this->api->get('subscriptions/' . $this->subscriptionId($subscription)));

        $subscription->setPendingPlan(null);
        $subscription->setPendingPlanChangeAt(null);
        $this->subscriptions->save($subscription);
    }

    /**
     * Lets the subscription go from its schedule, if it has one. Stripe
     * refuses to cancel at period end a subscription a schedule manages, and
     * a schedule would undo a plan change made at once when its next phase
     * begins.
     *
     * @param array<string, mixed> $remote the Stripe subscription
     */
    public function release(array $remote): void
    {
        $schedule = self::scheduleOf($remote);

        if ($schedule !== null) {
            $this->api->post('subscription_schedules/' . $schedule . '/release');
        }
    }

    /**
     * @param array<string, mixed> $remote the Stripe subscription
     */
    public static function scheduleOf(array $remote): ?string
    {
        $schedule = $remote['schedule'] ?? null;

        if (is_array($schedule)) {
            $schedule = $schedule['id'] ?? null;
        }

        return is_string($schedule) && $schedule !== '' ? $schedule : null;
    }

    private function subscriptionId(Subscription $subscription): string
    {
        $subscriptionId = $subscription->getSubscriptionId();

        if ($subscriptionId === null || $subscriptionId === '') {
            throw new PaymentIntegrationException('This subscription is not billed by Stripe.');
        }

        return $subscriptionId;
    }
}
