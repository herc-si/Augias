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

use Augias\SaasBundle\Message\SendOnboardingEmailMessage;
use Augias\SaasBundle\Onboarding\OnboardingDispatcher;
use Augias\SaasBundle\Onboarding\OnboardingScheduleCalculator;
use Augias\SaasBundle\Onboarding\OnboardingStepRegistry;
use Augias\SaasBundle\Onboarding\UnfinishedSetup;
use Augias\SaasBundle\Tests\Onboarding\Fixtures\StepFirst;
use Augias\SaasBundle\Tests\Onboarding\Fixtures\StepSecond;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserSetting;
use Augias\UserBundle\Enum\UserSettingType;
use Augias\UserBundle\Repository\UserSettingRepositoryInterface;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Mockery as M;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Ulid;

final class OnboardingDispatcherTest extends TestCase
{
    use M\Adapter\Phpunit\MockeryPHPUnitIntegration;

    public function testDispatchesFirstStepWhenNoProgressAndTargetReached(): void
    {
        $user = $this->user();
        $subscription = $this->subscription();

        $userSettingRepository = M::mock(UserSettingRepositoryInterface::class);
        $userSettingRepository
            ->shouldReceive('getSetting')
            ->with($user, UserSettingType::OnboardingEmailSequenceLastStep)
            ->andReturnNull();

        $userSettingRepository
            ->shouldReceive('saveSetting')
            ->once()
            ->with($user, UserSettingType::OnboardingEmailSequenceLastStep, 'first');

        $messageBus = M::mock(MessageBusInterface::class);
        $messageBus
            ->shouldReceive('dispatch')
            ->once()
            ->withArgs(static fn (SendOnboardingEmailMessage $message): bool => $message->stepKey === 'first')
            ->andReturn(new Envelope(new SendOnboardingEmailMessage(new Ulid(), 'first')));

        $dispatcher = new OnboardingDispatcher(
            new OnboardingStepRegistry([new StepFirst(), new StepSecond()]),
            new OnboardingScheduleCalculator(),
            $this->unfinishedSetup(),
            $userSettingRepository,
            $messageBus,
            new MockClock('2025-01-01 00:00:00'),
            new NullLogger(),
        );

        $dispatcher->tick($user, $subscription);
    }

    public function testDispatchesNextStepAfterLast(): void
    {
        $user = $this->user();
        $subscription = $this->subscription();

        $existing = new UserSetting()->setValue('first');

        $userSettingRepository = M::mock(UserSettingRepositoryInterface::class);
        $userSettingRepository
            ->shouldReceive('getSetting')
            ->andReturn($existing);

        $userSettingRepository
            ->shouldReceive('saveSetting')
            ->once()
            ->with($user, UserSettingType::OnboardingEmailSequenceLastStep, 'second');

        $messageBus = M::mock(MessageBusInterface::class);
        $messageBus
            ->shouldReceive('dispatch')
            ->once()
            ->withArgs(static fn (SendOnboardingEmailMessage $message): bool => $message->stepKey === 'second')
            ->andReturn(new Envelope(new SendOnboardingEmailMessage(new Ulid(), 'second')));

        $dispatcher = new OnboardingDispatcher(
            new OnboardingStepRegistry([new StepFirst(), new StepSecond()]),
            new OnboardingScheduleCalculator(),
            $this->unfinishedSetup(),
            $userSettingRepository,
            $messageBus,
            new MockClock('2025-01-08 00:00:00'),
            new NullLogger(),
        );

        $dispatcher->tick($user, $subscription);
    }

    public function testNoOpWhenSequenceAlreadyComplete(): void
    {
        $user = $this->user();
        $subscription = $this->subscription();

        $existing = new UserSetting()->setValue('second');

        $userSettingRepository = M::mock(UserSettingRepositoryInterface::class);
        $userSettingRepository
            ->shouldReceive('getSetting')
            ->andReturn($existing);

        $userSettingRepository->shouldNotReceive('saveSetting');

        $messageBus = M::mock(MessageBusInterface::class);
        $messageBus->shouldNotReceive('dispatch');

        $dispatcher = new OnboardingDispatcher(
            new OnboardingStepRegistry([new StepFirst(), new StepSecond()]),
            new OnboardingScheduleCalculator(),
            $this->unfinishedSetup(),
            $userSettingRepository,
            $messageBus,
            new MockClock('2025-01-08 00:00:00'),
            new NullLogger(),
        );

        $dispatcher->tick($user, $subscription);
    }

    public function testNoDispatchWhenTargetTimeInFuture(): void
    {
        $user = $this->user();
        $subscription = $this->subscription();

        $existing = new UserSetting()->setValue('first');

        $userSettingRepository = M::mock(UserSettingRepositoryInterface::class);
        $userSettingRepository
            ->shouldReceive('getSetting')
            ->andReturn($existing);

        $userSettingRepository->shouldNotReceive('saveSetting');

        $messageBus = M::mock(MessageBusInterface::class);
        $messageBus->shouldNotReceive('dispatch');

        // Trial 2025-01-01 → 2025-01-08 (7 days). 2 steps → spacing = 3.5 days.
        // Step index 1 target = 2025-01-04 12:00:00. Clock at 2025-01-02 is before target.
        $dispatcher = new OnboardingDispatcher(
            new OnboardingStepRegistry([new StepFirst(), new StepSecond()]),
            new OnboardingScheduleCalculator(),
            $this->unfinishedSetup(),
            $userSettingRepository,
            $messageBus,
            new MockClock('2025-01-02 00:00:00'),
            new NullLogger(),
        );

        $dispatcher->tick($user, $subscription);
    }

    public function testAdvancesSettingBeforeDispatch(): void
    {
        $user = $this->user();
        $subscription = $this->subscription();

        $userSettingRepository = M::mock(UserSettingRepositoryInterface::class);
        $userSettingRepository
            ->shouldReceive('getSetting')
            ->andReturnNull();

        $order = [];

        $userSettingRepository
            ->shouldReceive('saveSetting')
            ->once()
            ->andReturnUsing(static function () use (&$order): void {
                $order[] = 'save';
            });

        $messageBus = M::mock(MessageBusInterface::class);
        $messageBus
            ->shouldReceive('dispatch')
            ->once()
            ->andReturnUsing(static function (SendOnboardingEmailMessage $message) use (&$order): Envelope {
                $order[] = 'dispatch';

                return new Envelope($message);
            });

        $dispatcher = new OnboardingDispatcher(
            new OnboardingStepRegistry([new StepFirst()]),
            new OnboardingScheduleCalculator(),
            $this->unfinishedSetup(),
            $userSettingRepository,
            $messageBus,
            new MockClock('2025-01-01 00:00:00'),
            new NullLogger(),
        );

        $dispatcher->tick($user, $subscription);

        self::assertSame(['save', 'dispatch'], $order);
    }

    /**
     * Both late: the second waits two days after the first, not an hour.
     */
    public function testTwoLateStepsDoNotGoOutTogether(): void
    {
        self::assertSame([], $this->dispatchedAt('2025-02-01 00:00:00', '2025-01-31 22:00:00', $this->unfinishedSetup()));
        self::assertSame(['second'], $this->dispatchedAt('2025-02-02 00:00:00', '2025-01-31 00:30:00', $this->unfinishedSetup()));
    }

    public function testAnUnfinishedSetupHoldsEverythingButTheWelcome(): void
    {
        $setup = $this->unfinishedSetup('2025-01-31 00:00:00');

        self::assertSame(['first'], $this->dispatchedAt('2025-02-01 00:00:00', null, $setup));
        self::assertSame([], $this->dispatchedAt('2025-02-04 00:00:00', '2025-02-01 00:00:00', $setup));
    }

    /**
     * @return list<string> the steps sent, on a two-month trial begun 2025-01-01
     */
    private function dispatchedAt(string $now, ?string $welcomedAt, UnfinishedSetup $setup): array
    {
        $last = $welcomedAt === null ? null : new UserSetting()->setValue('first')->setUpdated(new DateTimeImmutable($welcomedAt));
        $settings = self::createStub(UserSettingRepositoryInterface::class);
        $settings->method('getSetting')->willReturn($last);

        $sent = [];
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (SendOnboardingEmailMessage $message) use (&$sent): Envelope {
            $sent[] = $message->stepKey;

            return new Envelope($message);
        });

        $user = $this->user();
        $user->setCreated(new DateTimeImmutable('2025-01-31 00:00:00'));
        $subscription = $this->subscription();
        $subscription->setEndDate(CarbonImmutable::parse('2025-03-01 00:00:00'));

        new OnboardingDispatcher(
            new OnboardingStepRegistry([new StepFirst(), new StepSecond()]),
            new OnboardingScheduleCalculator(),
            $setup,
            $settings,
            $bus,
            new MockClock($now),
            new NullLogger(),
        )->tick($user, $subscription);

        return $sent;
    }

    /**
     * Finished, unless given when it was started.
     */
    private function unfinishedSetup(?string $startedAt = null): UnfinishedSetup
    {
        $settings = self::createStub(UserSettingRepositoryInterface::class);
        $settings->method('getSetting')->willReturnCallback(
            static fn (User $user, UserSettingType $type): ?UserSetting => $startedAt !== null && $type === UserSettingType::OnboardingStartedAt ? new UserSetting()->setValue($startedAt) : null,
        );

        return new UnfinishedSetup($settings, new MockClock('2025-02-04 00:00:00'));
    }

    private function subscription(): Subscription
    {
        $subscription = new Subscription();
        $subscription->setStartDate(CarbonImmutable::parse('2025-01-01 00:00:00'));
        $subscription->setEndDate(CarbonImmutable::parse('2025-01-08 00:00:00'));

        return $subscription;
    }

    private function user(): User
    {
        $user = new User();
        $idProperty = new ReflectionProperty($user, 'id');
        $idProperty->setValue($user, new Ulid());

        return $user;
    }
}
