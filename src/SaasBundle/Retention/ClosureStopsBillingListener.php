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

namespace Augias\SaasBundle\Retention;

use Augias\CoreBundle\Company\ClosureReason;
use Augias\CoreBundle\Company\ClosureWarning;
use Augias\CoreBundle\Company\Event\CompanyClosureCancelled;
use Augias\CoreBundle\Company\Event\CompanyClosureScheduled;
use Augias\CoreBundle\Company\Event\CompanyPurging;
use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Action\CancelSubscriptionAction;
use Augias\SaasBundle\Payment\Stripe\SubscriptionCancellation;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use function sprintf;

/**
 * A company closing stops paying (found on 01/12/2026: a company closed and
 * deleted stayed subscribed at Stripe, charged each month, and HERC SI issued
 * no invoice since the subscription was gone here).
 *
 * - The owner asks for the closure: renewals stop at the end of the period
 *   paid, as a cancellation would.
 * - The closure is called off: that cancellation, and only that one, is
 *   resumed; a cancellation the customer made on their own stays.
 * - The company is deleted: a subscription still running ends at once.
 *
 * Only the company's own subscription: a company covered by another's does
 * not end its host's. A failure at Stripe never stops the closure; it goes to
 * the error journal, whose alert asks for it to be done by hand.
 *
 * @see \Augias\SaasBundle\Tests\Retention\ClosureStopsBillingListenerTest
 */
final readonly class ClosureStopsBillingListener implements ClosureWarning
{
    public function __construct(
        private SubscriptionRepositoryInterface $subscriptions,
        private SubscriptionCancellation $cancellation,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Told in the closure dialog before the owner confirms: renewals stop,
     * nothing is refunded, calling the closure off resumes them.
     */
    public function warningFor(Company $company, string $occasion = ClosureWarning::CLOSURE): ?array
    {
        // Cancelling is what the page is about: it says so itself.
        if ($occasion !== ClosureWarning::CLOSURE) {
            return null;
        }

        $subscription = $this->subscriptions->findOneBy(['subscriber' => $company]);

        if (! $subscription instanceof Subscription || ! $this->cancellation->applies($subscription) || ! CancelSubscriptionAction::canBeCancelled($subscription)) {
            return null;
        }

        return ['template' => '@AugiasSaas/subscription/_closure_warning.html.twig', 'context' => ['endsAt' => $subscription->getEndDate()]];
    }

    #[AsEventListener]
    public function onScheduled(CompanyClosureScheduled $event): void
    {
        // A subscription that ended is what scheduled this one.
        if ($event->reason !== ClosureReason::Requested) {
            return;
        }

        $this->attempt($event->company, 'stop the renewals of', fn (Subscription $subscription) => $this->cancellation->atPeriodEnd($subscription, forClosure: true));
    }

    #[AsEventListener]
    public function onCancelled(CompanyClosureCancelled $event): void
    {
        $this->attempt($event->company, 'resume', fn (Subscription $subscription) => $this->cancellation->resume($subscription, onlyIfForClosure: true));
    }

    #[AsEventListener]
    public function onPurging(CompanyPurging $event): void
    {
        $this->attempt($event->company, 'end', fn (Subscription $subscription) => $this->cancellation->now($subscription));
    }

    /**
     * @param callable(Subscription): mixed $action
     */
    private function attempt(Company $company, string $what, callable $action): void
    {
        $subscription = $this->subscriptions->findOneBy(['subscriber' => $company]);

        if (! $subscription instanceof Subscription || ! $this->cancellation->applies($subscription)) {
            return;
        }

        try {
            $action($subscription);
        } catch (PaymentIntegrationException $e) {
            $this->logger->error(sprintf('Could not %s the Stripe subscription of a closing company: do it by hand in Stripe.', $what), [
                'company' => (string) $company->getId(),
                'stripe_subscription' => $subscription->getSubscriptionId(),
                'exception' => $e,
            ]);
        }
    }
}
