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

use Augias\SaasBundle\Gift\GiftRefused;
use DateInterval;
use DateTimeImmutable;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use SolidWorx\Platform\SaasBundle\Subscription\SubscriptionManager;
use function in_array;
use function is_int;

/**
 * Pushes back the next payment of a subscription Stripe bills: the way
 * Stripe gives free time is a trial on a running subscription.
 *
 * The trial ends at the next payment date plus the time offered, so the
 * period already paid for is kept and the gift comes on top of it. Nothing is
 * prorated: no credit for the paid period, no charge now. Stripe then bills
 * on the new date and the billing cycle starts again from it.
 *
 * The local subscription is brought to what Stripe now holds at once — a
 * trial billed by Stripe, shown to the customer as "subscribed, first
 * payment on…" — rather than waiting for the webhook, which says the same.
 */
final readonly class StripeFreeTime
{
    public function __construct(
        private StripeApi $api,
        private SubscriptionManager $subscriptionManager,
    ) {
    }

    /**
     * @return array{DateTimeImmutable, DateTimeImmutable} the next payment before, and after
     */
    public function pushBack(Subscription $subscription, DateInterval $time, DateTimeImmutable $latest): array
    {
        $id = (string) $subscription->getSubscriptionId();

        try {
            $remote = $this->api->get('subscriptions/' . $id);
        } catch (PaymentIntegrationException $e) {
            throw new GiftRefused(GiftRefused::STRIPE, previous: $e);
        }

        $status = $remote['status'] ?? null;

        if (($remote['cancel_at_period_end'] ?? false) === true || ($remote['cancel_at'] ?? null) !== null) {
            throw new GiftRefused(GiftRefused::CANCELLED);
        }

        if (! in_array($status, ['active', 'trialing'], true)) {
            throw new GiftRefused(GiftRefused::BILLING_STATE);
        }

        $trialEnd = $remote['trial_end'] ?? null;
        $previous = $status === 'trialing' && is_int($trialEnd)
            ? StripeIntegration::fromTimestamp($trialEnd)
            : StripeIntegration::periodEnd($remote);
        $next = $previous->add($time);

        if ($next > $latest) {
            throw new GiftRefused(GiftRefused::TOO_LONG);
        }

        try {
            $this->api->post('subscriptions/' . $id, [
                'trial_end' => $next->getTimestamp(),
                'proration_behavior' => 'none',
            ]);
        } catch (PaymentIntegrationException $e) {
            throw new GiftRefused(GiftRefused::STRIPE, previous: $e);
        }

        $this->subscriptionManager->startTrial($subscription, $next);

        return [$previous, $next];
    }
}
