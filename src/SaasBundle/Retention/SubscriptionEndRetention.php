<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\SaasBundle\Retention;

use Augias\CoreBundle\Company\ClosureReason;
use Augias\CoreBundle\Company\ClosureSchedule;
use Augias\CoreBundle\Company\CompanyClosure;
use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Subscription\CompanyHandoverNotifier;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use function array_map;
use function in_array;
use function max;
use function sprintf;

/**
 * What the terms of service promise once a subscription is over: the data
 * stays RETENTION_DAYS so it can be exported, then goes.
 *
 * Rather than a second deletion path, the end of a subscription schedules the
 * company's closure, with its own reason: the reminder a week before, the
 * deletion itself and the emails are those of a closure the owner asks for.
 * Renewing calls it off — here each day, and at once through
 * {@see RenewalCancelsClosureListener}.
 *
 * @see \Augias\SaasBundle\Tests\Retention\SubscriptionEndRetentionTest
 */
final readonly class SubscriptionEndRetention implements ClosureSchedule
{
    public const int RETENTION_DAYS = 90;

    /** The statuses after which nothing more is billed: the contract is over once the end date has passed. */
    private const array ENDED = [SubscriptionStatus::CANCELLED, SubscriptionStatus::EXPIRED, SubscriptionStatus::TRIAL];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CompanyClosure $closure,
        private ClockInterface $clock,
        private CoveredSubscriptionProvider $coverage,
        private CompanyHandoverNotifier $notifier,
    ) {
    }

    public static function hasEnded(Subscription $subscription, DateTimeImmutable $now): bool
    {
        // Subscribed during the trial: its end is the first payment, which
        // Stripe reports; an ended trial is one nobody subscribed from.
        if (SubscriptionStatus::TRIAL === $subscription->getStatus() && $subscription->isExternallyBilled()) {
            return false;
        }

        return in_array($subscription->getStatus(), self::ENDED, true) && $subscription->getEndDate() <= $now;
    }

    public function reconcile(): void
    {
        $now = DateTimeImmutable::createFromInterface($this->clock->now());

        // Those ended, and those whose company is closing on an end since renewed.
        /** @var list<Subscription> $subscriptions */
        $subscriptions = $this->entityManager->createQueryBuilder()
            ->select('s', 'c')
            ->from(Subscription::class, 's')
            ->join('s.subscriber', 'c')
            ->where('s.status IN (:ended) AND s.endDate <= :now')
            ->orWhere('c.closureReason = :reason')
            ->setParameter('ended', array_map(static fn (SubscriptionStatus $status): string => $status->value, self::ENDED))
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('reason', ClosureReason::SubscriptionEnded->value)
            ->getQuery()
            ->getResult();

        // Handed over by their agency, and no plan taken in the time given:
        // their own subscription, still pending, is in neither.
        foreach ($this->coverage->ranOut() as $company) {
            $own = $this->coverage->getSubscriptionFor($company);

            if ($own instanceof Subscription && ! in_array($own, $subscriptions, true)) {
                $subscriptions[] = $own;
            }
        }

        foreach ($subscriptions as $subscription) {
            $company = $subscription->getSubscriber();

            if (! $company instanceof Company) {
                continue;
            }

            if ($this->coverage->hostOf($company) instanceof Company) {
                // A covered company goes, or stays, with its host's subscription,
                // whatever became of its own (an ended trial, a cancelled plan).
                // Read here too: a renewal takes the host out of this list at once.
                $subscription = $this->coverage->getSubscriptionFor($company) ?? $subscription;
                $targets = [$company];
            } else {
                // The companies this subscription paid for go, or stay, with it.
                $targets = [$company, ...$this->coverage->coveredBy($company)];
            }

            $ended = self::hasEnded($subscription, $now);

            foreach ($targets as $target) {
                $reason = $target->getClosureReason();
                // Its manager still has time to take it over: not read-only yet.
                $ranOutOn = $this->coverage->ranOutOn($target);
                $over = ($ended && ! $this->coverage->worksUntil($target) instanceof DateTimeImmutable) || $ranOutOn instanceof DateTimeImmutable;

                $warnedUntil = $this->coverage->warnOnce($target);

                if ($warnedUntil instanceof DateTimeImmutable) {
                    $this->notifier->agencyStopped($target, $warnedUntil);
                }

                if ($over && null === $reason) {
                    $this->closure->scheduleAt($target, $this->deletionDate($ranOutOn ?? $subscription->getEndDate(), $now), ClosureReason::SubscriptionEnded);
                } elseif (! $over && ClosureReason::SubscriptionEnded === $reason) {
                    $this->closure->cancel($target);
                }
            }
        }
    }

    /**
     * RETENTION_DAYS after the end — but never with less notice than an owner
     * gets when asking, for a subscription that ended before this was in place.
     */
    private function deletionDate(DateTimeInterface $endedOn, DateTimeImmutable $now): DateTimeImmutable
    {
        $end = DateTimeImmutable::createFromInterface($endedOn);

        return max(
            $end->modify(sprintf('+%d days', self::RETENTION_DAYS)),
            $now->modify(sprintf('+%d days', CompanyClosure::GRACE_DAYS)),
        );
    }
}
