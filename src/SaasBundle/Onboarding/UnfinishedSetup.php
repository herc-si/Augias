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

use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\UserSettingType;
use Augias\UserBundle\Repository\UserSettingRepositoryInterface;
use DateTimeImmutable;
use DateTimeInterface;
use Psr\Clock\ClockInterface;
use function in_array;
use function max;

/**
 * Someone who began the setup journey and left it half way: when to remind
 * them, and how long the trial emails wait for that reminder. "Add your first
 * client" makes no sense to someone who has not said who their company is.
 *
 * @see \Augias\SaasBundle\Tests\Onboarding\UnfinishedSetupTest
 */
final readonly class UnfinishedSetup
{
    private const string QUIET = '-2 days';

    public function __construct(
        private UserSettingRepositoryInterface $settings,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Two days since the account was opened or last used, and never reminded.
     */
    public function isReminderDue(User $user): bool
    {
        if (! $this->awaitsReminder($user)) {
            return false;
        }

        $lastSeen = max(
            $user->getCreated()?->getTimestamp() ?? 0,
            $user->getLastLogin()?->getTimestamp() ?? 0,
        );

        return $lastSeen <= $this->clock->now()->modify(self::QUIET)->getTimestamp();
    }

    public function markReminded(User $user): void
    {
        $this->settings->saveSetting($user, UserSettingType::SetupReminderSentAt, $this->clock->now()->format(DateTimeInterface::ATOM));
    }

    /**
     * The reminder is still to come, or went out less than two days ago.
     */
    public function holdsTrialEmails(User $user): bool
    {
        if (! $this->isUnderWay($user)) {
            return false;
        }

        $sentAt = $this->value($user, UserSettingType::SetupReminderSentAt);

        if ($sentAt === null) {
            return $this->awaitsReminder($user);
        }

        return new DateTimeImmutable($sentAt) > $this->clock->now()->modify(self::QUIET);
    }

    private function awaitsReminder(User $user): bool
    {
        return $this->isUnderWay($user)
            && $this->value($user, UserSettingType::SetupReminderSentAt) === null
            && $user->getCreated() >= $this->clock->now()->modify(SignupReminders::WINDOW);
    }

    /**
     * Never true for someone invited into a company: they have no journey.
     */
    private function isUnderWay(User $user): bool
    {
        return $this->value($user, UserSettingType::OnboardingStartedAt) !== null
            && ! in_array($this->value($user, UserSettingType::OnboardComplete), ['true', 'dismissed'], true);
    }

    private function value(User $user, UserSettingType $type): ?string
    {
        return $this->settings->getSetting($user, $type)?->getValue();
    }
}
