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

namespace Augias\SaasBundle\Onboarding;

use DateTimeImmutable;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use function intdiv;
use function max;
use function min;

/**
 * Spreads onboarding emails proportionally across the trial window so the
 * cadence adapts to each Plan's trialDuration, except the first two after the
 * welcome: on a two-month trial, "add your first client" came on day eight,
 * long after a newcomer had given up.
 *
 * @see \Augias\SaasBundle\Tests\Onboarding\OnboardingScheduleCalculatorTest
 */
final class OnboardingScheduleCalculator
{
    private const int DAY = 86400;

    /**
     * The latest day for the steps at these positions (first client, first
     * invoice), however long the trial.
     */
    private const array LATEST_DAY = [1 => 2, 2 => 5];

    /**
     * Two emails that are both late never go out an hour apart.
     */
    private const int GAP_DAYS = 2;

    /**
     * Target send time for the step at the given zero-based position, relative
     * to the subscription's trial start.
     *
     * With N steps over duration D: spacing = D / N, step i fires at
     * trialStart + i * spacing. Step 0 fires at trial start; the last step
     * fires just before trial end, leaving the upgrade offer anchored near
     * expiry regardless of trial length.
     */
    public function targetTimeFor(Subscription $subscription, int $stepIndex, int $stepCount): DateTimeImmutable
    {
        $trialStart = DateTimeImmutable::createFromInterface($subscription->getStartDate());

        if ($stepIndex <= 0 || $stepCount <= 1) {
            return $trialStart;
        }

        $offsetSeconds = $this->spacing($subscription, $stepCount) * $stepIndex;

        if (isset(self::LATEST_DAY[$stepIndex])) {
            $offsetSeconds = min($offsetSeconds, self::LATEST_DAY[$stepIndex] * self::DAY);
        }

        return $trialStart->modify('+' . $offsetSeconds . ' seconds');
    }

    /**
     * When the next email may go out at the earliest, given when the previous
     * one did. Shorter than two days only on a trial too short for that.
     */
    public function earliestAfter(DateTimeImmutable $previous, Subscription $subscription, int $stepCount): DateTimeImmutable
    {
        $seconds = min($this->spacing($subscription, $stepCount), self::GAP_DAYS * self::DAY);

        // An hour less: the run that is due must not miss by a few seconds.
        return $previous->modify('+' . max(0, $seconds - 3600) . ' seconds');
    }

    private function spacing(Subscription $subscription, int $stepCount): int
    {
        $total = $subscription->getEndDate()->getTimestamp() - $subscription->getStartDate()->getTimestamp();

        return intdiv(max(0, $total), max(1, $stepCount));
    }
}
