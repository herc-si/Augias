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

namespace Augias\SaasBundle\Gift;

use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Entity\GiftedTime;
use Augias\SaasBundle\Payment\Stripe\StripeFreeTime;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Entity\SubscriptionLog;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionLogType;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use function sprintf;
use function trim;

/**
 * Offers a company days, weeks or months, for a reason the customer is told.
 *
 * What the time is added to depends on where the subscription stands:
 *
 * - billed by Stripe and running: the next payment moves back by that much
 *   (StripeFreeTime). The period already paid for is kept;
 * - in a trial with no card: the trial ends that much later;
 * - with nothing running — a trial that ran out, a subscription that ended,
 *   one never activated: a trial on its plan starts now, for that long. A
 *   customer who waited out an outage gets back in without paying first.
 *
 * Refused, with the reason, where adding time would mean nothing or would
 * fight the billing: a plan set by hand (it has no end), a company another
 * one pays for (the time goes to the one that pays), a subscription the
 * customer cancelled (resuming it is theirs to decide), one whose payment
 * failed (the card first), and more than two years ahead (Stripe's limit).
 *
 * Every gift is written down twice: in the subscription's log, like any
 * change to it, and as a GiftedTime row, which the customer's page lists.
 *
 * @see \Augias\SaasBundle\Tests\Gift\GiftedTimeGranterTest
 */
// Public: the operator console, which is not part of Augias, calls it.
#[Autoconfigure(public: true)]
final readonly class GiftedTimeGranter
{
    /**
     * How far ahead an end may be pushed: Stripe refuses a trial longer than
     * this, and a local one should not outlast what Stripe would allow.
     */
    private const string LATEST = '+730 days';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CoveredSubscriptionProvider $coverage,
        private StripeFreeTime $stripe,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws GiftRefused
     */
    public function grant(Company $company, int $amount, GiftUnit $unit, GiftReason $reason, ?string $comment, string $operator): GiftedTime
    {
        if ($amount < 1 || $amount > $unit->maximum()) {
            throw new GiftRefused(GiftRefused::AMOUNT);
        }

        if ($this->coverage->hostOf($company) instanceof Company) {
            throw new GiftRefused(GiftRefused::COVERED);
        }

        $subscription = $this->entityManager->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]);

        if (! $subscription instanceof Subscription) {
            throw new GiftRefused(GiftRefused::NO_SUBSCRIPTION);
        }

        $now = DateTimeImmutable::createFromInterface($this->clock->now());
        $latest = $now->modify(self::LATEST);
        $time = $unit->interval($amount);
        $status = $subscription->getStatus();
        $end = DateTimeImmutable::createFromInterface($subscription->getEndDate());
        $billed = $subscription->isExternallyBilled() && $this->stillBilled($subscription, $now);

        if ($billed) {
            [$previous, $next] = $this->stripe->pushBack($subscription, $time, $latest);
            $logType = SubscriptionLogType::RENEWED;
        } elseif ($status === SubscriptionStatus::ACTIVE) {
            throw new GiftRefused(GiftRefused::NO_END);
        } elseif ($status === SubscriptionStatus::TRIAL && $end > $now) {
            // A trial with no card, still running: it ends later.
            $previous = $end;
            $next = $this->noLaterThan($end->add($time), $latest);
            $subscription->setEndDate($next);
            $logType = SubscriptionLogType::RENEWED;
        } else {
            // Nothing running: a trial on its plan, from now. Stripe no longer
            // has a say over a subscription that has ended.
            $previous = $end;
            $next = $this->noLaterThan($now->add($time), $latest);
            $subscription
                ->setStatus(SubscriptionStatus::TRIAL)
                ->setStartDate($now)
                ->setEndDate($next)
                ->setSubscriptionId(null);
            $logType = SubscriptionLogType::TRIAL_STARTED;
        }

        $comment = $comment === null || trim($comment) === '' ? null : trim($comment);

        $gift = new GiftedTime(
            company: $company,
            plan: $subscription->getPlan(),
            amount: $amount,
            unit: $unit,
            reason: $reason,
            comment: $comment,
            grantedBy: $operator,
            grantedAt: $now,
            previousEnd: $previous,
            newEnd: $next,
            billedByStripe: $billed,
        );
        $this->entityManager->persist($gift);

        $log = new SubscriptionLog()
            ->setType($logType)
            ->setComment(sprintf('Time offered from the operator console by %s: %d %s (%s)', $operator, $amount, $unit->value, $reason->value))
            ->setMetadata([
                'gift' => true,
                'reason' => $reason->value,
                'amount' => $amount,
                'unit' => $unit->value,
                'previous_end' => $previous->format(DATE_ATOM),
                'new_end' => $next->format(DATE_ATOM),
                'billed_by_stripe' => $billed,
            ]);
        $subscription->addLog($log);
        $this->entityManager->persist($log);

        $this->entityManager->flush();

        return $gift;
    }

    /**
     * Whether Stripe still bills it, and so holds the date to push back. A
     * cancellation runs until the end of the period paid for.
     */
    private function stillBilled(Subscription $subscription, DateTimeImmutable $now): bool
    {
        return match ($subscription->getStatus()) {
            SubscriptionStatus::ACTIVE, SubscriptionStatus::TRIAL => true,
            SubscriptionStatus::CANCELLED => $subscription->getEndDate() > $now
                ? throw new GiftRefused(GiftRefused::CANCELLED)
                : false,
            SubscriptionStatus::PAST_DUE, SubscriptionStatus::UNPAID, SubscriptionStatus::PAUSED, SubscriptionStatus::PENDING => throw new GiftRefused(GiftRefused::BILLING_STATE),
            default => false,
        };
    }

    private function noLaterThan(DateTimeImmutable $end, DateTimeImmutable $latest): DateTimeImmutable
    {
        if ($end > $latest) {
            throw new GiftRefused(GiftRefused::TOO_LONG);
        }

        return $end;
    }
}
