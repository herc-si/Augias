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

namespace Augias\CronBundle\Tests\DependencyInjection\Compiler;

use Augias\CronBundle\DependencyInjection\Compiler\StatefulSchedulePass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Scheduler\Generator\MessageGenerator;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;

#[CoversClass(StatefulSchedulePass::class)]
final class StatefulSchedulePassTest extends TestCase
{
    public function testEveryScheduleKeepsItsStateOutsideTheCache(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(StatefulSchedulePass::STATE_SERVICE, new Definition(ArrayAdapter::class));
        $container->setDefinition('scheduler.provider.accounting_threshold_check', new Definition(Schedule::class));
        $container->setDefinition('some.other.service', new Definition(stdClass::class));

        new StatefulSchedulePass()->process($container);

        $calls = $container->getDefinition('scheduler.provider.accounting_threshold_check')->getMethodCalls();
        self::assertEquals([
            ['stateful', [new Reference(StatefulSchedulePass::STATE_SERVICE)], true],
            ['processOnlyLastMissedRun', [true], true],
        ], $calls);
        self::assertSame([], $container->getDefinition('some.other.service')->getMethodCalls());
    }

    public function testAScheduleThatAlreadyHasAStateIsLeftAlone(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(StatefulSchedulePass::STATE_SERVICE, new Definition(ArrayAdapter::class));
        $container->setDefinition('scheduler.provider.own', (new Definition(Schedule::class))->addMethodCall('stateful', [new Reference('cache.own')]));

        new StatefulSchedulePass()->process($container);

        self::assertCount(1, $container->getDefinition('scheduler.provider.own')->getMethodCalls());
    }

    /**
     * What happened on app-test on 29/11/2026: the worker that started at
     * 15:38:59 stopped at its time limit, and the next one came up at
     * 16:39:00.010, ten milliseconds after the daily run was due.
     */
    public function testARunDueWhileTheWorkerRestartsIsStillPlayed(): void
    {
        $state = new ArrayAdapter();

        self::assertSame([], $this->messagesSeenBy($this->stateful($state), '2026-11-29 15:38:59', '2026-11-29 16:38:59.900'));
        self::assertCount(1, $this->messagesSeenBy($this->stateful($state), '2026-11-29 16:39:00.010', '2026-11-29 16:39:00.020'));
    }

    public function testWithoutAStateThatRunIsLost(): void
    {
        self::assertSame([], $this->messagesSeenBy($this->daily(), '2026-11-29 15:38:59', '2026-11-29 16:38:59.900'));
        self::assertSame([], $this->messagesSeenBy($this->daily(), '2026-11-29 16:39:00.010', '2026-11-29 16:39:00.020'));
    }

    public function testAfterALongStopAnHourlyTaskRunsOnceNotOncePerHourLost(): void
    {
        $state = new ArrayAdapter();
        $hourly = fn (): Schedule => new Schedule()->add(RecurringMessage::cron('5 * * * *', new stdClass()))->stateful($state)->processOnlyLastMissedRun(true);

        self::assertCount(1, $this->messagesSeenBy($hourly(), '2026-11-29 08:00:00', '2026-11-29 08:05:00'));
        self::assertCount(1, $this->messagesSeenBy($hourly(), '2026-11-29 14:30:00', '2026-11-29 14:30:01'));
    }

    private function daily(): Schedule
    {
        return new Schedule()->add(RecurringMessage::cron('39 16 * * *', new stdClass()));
    }

    private function stateful(ArrayAdapter $state): Schedule
    {
        return $this->daily()->stateful($state)->processOnlyLastMissedRun(true);
    }

    /**
     * A worker that starts at $start and asks for its messages at $start,
     * then once more at $last, as messenger:consume does while it runs.
     *
     * @return list<object>
     */
    private function messagesSeenBy(Schedule $schedule, string $start, string $last): array
    {
        $clock = new MockClock($start . ' UTC');
        $generator = new MessageGenerator($schedule, 'test', $clock);

        $messages = iterator_to_array($generator->getMessages(), false);
        $clock->modify($last . ' UTC');

        return [...$messages, ...iterator_to_array($generator->getMessages(), false)];
    }
}
