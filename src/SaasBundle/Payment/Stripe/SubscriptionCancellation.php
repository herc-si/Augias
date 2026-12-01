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
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function in_array;

/**
 * Ends a subscription billed by Stripe. The customer portal only changes the
 * payment method (live configuration of 25/11/2026), and Augias had no way
 * to cancel: the terms promise one from the account (art. 8), and a company
 * closed and deleted kept being charged (found on 01/12/2026).
 *
 * Cancelling ends at the period paid, as the terms say, with no refund. A
 * change of plan waiting for that date has no object any more and is let go.
 * After each change at Stripe, the local subscription is read again from
 * Stripe (StripeSubscriptionSync), so that what Augias shows is what Stripe
 * holds, whether or not the webhook has arrived yet.
 *
 * A cancellation made because the company is closing is marked on the Stripe
 * subscription, so that calling the closure off resumes that one and never
 * one the customer asked for on their own.
 *
 * @see \Augias\SaasBundle\Tests\Payment\Stripe\SubscriptionCancellationTest
 */
final readonly class SubscriptionCancellation
{
    public const string CLOSURE_METADATA_KEY = 'augias_cancelled_for_closure';

    public function __construct(
        private StripeApi $api,
        private StripeSubscriptionSync $sync,
        #[Autowire(env: 'AUGIAS_SAAS_PAYMENT_PROVIDER')]
        private string $provider = 'stripe',
    ) {
    }

    /**
     * Whether this subscription is one Augias can end at Stripe.
     */
    public function applies(Subscription $subscription): bool
    {
        return $this->provider === 'stripe' && $subscription->isExternallyBilled();
    }

    /**
     * @return DateTimeImmutable|null the day the subscription ends, or null
     *                                when there was nothing running to cancel
     */
    public function atPeriodEnd(Subscription $subscription, bool $forClosure = false): ?DateTimeImmutable
    {
        $remote = $this->running($subscription);

        if ($remote === null) {
            return null;
        }

        $id = (string) $remote['id'];

        // Stripe refuses to cancel a subscription a schedule manages.
        $schedule = StripePlanSchedule::scheduleOf($remote);
        if ($schedule !== null) {
            $this->api->post('subscription_schedules/' . $schedule . '/release');
        }

        $remote = $this->api->post('subscriptions/' . $id, [
            'cancel_at_period_end' => 'true',
            'metadata' => [self::CLOSURE_METADATA_KEY => $forClosure ? '1' : ''],
        ]);

        $this->sync->sync($id);

        return StripeIntegration::periodEnd($remote);
    }

    /**
     * Calls a cancellation off while the period still runs.
     *
     * @param bool $onlyIfForClosure resume only a cancellation the closure made
     *
     * @return bool whether a cancellation was called off
     */
    public function resume(Subscription $subscription, bool $onlyIfForClosure = false): bool
    {
        $remote = $this->running($subscription);

        if ($remote === null || ($remote['cancel_at_period_end'] ?? false) !== true) {
            return false;
        }

        if ($onlyIfForClosure && ($remote['metadata'][self::CLOSURE_METADATA_KEY] ?? '') !== '1') {
            return false;
        }

        $id = (string) $remote['id'];
        $this->api->post('subscriptions/' . $id, [
            'cancel_at_period_end' => 'false',
            'metadata' => [self::CLOSURE_METADATA_KEY => ''],
        ]);

        $this->sync->sync($id);

        return true;
    }

    /**
     * Ends the subscription at once, with no refund: the company it pays
     * for is being deleted, and nothing may be charged after that.
     */
    public function now(Subscription $subscription): bool
    {
        $remote = $this->running($subscription);

        if ($remote === null) {
            return false;
        }

        $this->api->delete('subscriptions/' . $remote['id']);

        return true;
    }

    /**
     * @return array<string, mixed>|null the Stripe subscription, unless it has already ended
     */
    private function running(Subscription $subscription): ?array
    {
        if (! $this->applies($subscription)) {
            return null;
        }

        $remote = $this->api->get('subscriptions/' . $subscription->getSubscriptionId());

        if (! isset($remote['id']) || in_array($remote['status'] ?? null, ['canceled', 'incomplete_expired'], true)) {
            return null;
        }

        return $remote;
    }
}
