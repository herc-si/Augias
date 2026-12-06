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

namespace Augias\SaasBundle\Tests\Onboarding;

use Augias\SaasBundle\Onboarding\UnfinishedSetup;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserSetting;
use Augias\UserBundle\Enum\UserSettingType;
use Augias\UserBundle\Repository\UserSettingRepositoryInterface;
use DateTime;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class UnfinishedSetupTest extends TestCase
{
    private const string NOW = '2026-12-06 12:00:00';

    /**
     * @param array<string, string> $settings
     */
    #[DataProvider('cases')]
    public function testWhoIsRemindedAndWhoseTrialEmailsWait(string $created, ?string $lastLogin, array $settings, bool $due, bool $holds): void
    {
        $user = new User();
        $user->setCreated(new DateTimeImmutable($created));

        if ($lastLogin !== null) {
            $user->setLastLogin(new DateTime($lastLogin));
        }

        $repository = self::createStub(UserSettingRepositoryInterface::class);
        $repository->method('getSetting')->willReturnCallback(
            static fn (User $user, UserSettingType $type): ?UserSetting => isset($settings[$type->value]) ? new UserSetting()->setValue($settings[$type->value]) : null,
        );

        $setup = new UnfinishedSetup($repository, new MockClock(self::NOW));

        self::assertSame($due, $setup->isReminderDue($user), 'reminder due');
        self::assertSame($holds, $setup->holdsTrialEmails($user), 'trial emails held');
    }

    /**
     * @return iterable<string, array{string, ?string, array<string, string>, bool, bool}>
     */
    public static function cases(): iterable
    {
        $started = ['onboarding_started_at' => '2026-12-02 19:12:58'];

        yield 'left half way, two quiet days' => ['2026-12-02 19:12:00', '2026-12-02 19:12:58', $started, true, true];
        yield 'signed in yesterday' => ['2026-12-02 19:12:00', '2026-12-05 19:00:00', $started, false, true];
        yield 'opened yesterday' => ['2026-12-05 19:12:00', null, $started, false, true];
        yield 'finished' => ['2026-12-02 19:12:00', null, $started + ['onboard_complete' => 'true'], false, false];
        yield 'dismissed' => ['2026-12-02 19:12:00', null, $started + ['onboard_complete' => 'dismissed'], false, false];
        yield 'never started: invited into a company' => ['2026-12-02 19:12:00', null, [], false, false];
        yield 'reminded yesterday' => ['2026-12-02 19:12:00', null, $started + ['setup_reminder_sent_at' => '2026-12-05T13:00:00+00:00'], false, true];
        yield 'reminded three days ago' => ['2026-11-30 19:12:00', null, $started + ['setup_reminder_sent_at' => '2026-12-03T11:00:00+00:00'], false, false];
        yield 'an old account' => ['2026-11-01 19:12:00', null, $started, false, false];
    }
}
