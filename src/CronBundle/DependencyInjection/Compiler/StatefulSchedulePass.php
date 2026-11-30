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

namespace Augias\CronBundle\DependencyInjection\Compiler;

use Override;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Scheduler\Schedule;

/**
 * Makes every schedule remember where it stopped, so that a run due while
 * the scheduler worker was restarting still happens.
 *
 * The worker stops after an hour (--time-limit=3600) and is started again.
 * A schedule with no state starts counting from the moment the new worker
 * comes up: a run due in the second the two workers swapped is skipped,
 * and for a #daily task that means a whole day without it (the threshold
 * check on 29/11/2026). With a state, the new worker starts from the last
 * run the old one handled, and catches up what fell in between.
 *
 * After a longer stop (a deploy, a server reboot), only the last missed run
 * of each task is played: an #hourly task runs once, not once per hour lost.
 *
 * The state is kept under AUGIAS_CONFIG_DIR/scheduler, the instance's own
 * volume (STATE_SERVICE). It was in cache.app until 30/11/2026, which lives in
 * the container: gone with every new image, and gone at every restart once the
 * cache is in memory (a read-only container with its cache on a tmpfs).
 *
 * @see \Augias\CronBundle\Tests\DependencyInjection\Compiler\StatefulSchedulePassTest
 */
final class StatefulSchedulePass implements CompilerPassInterface
{
    public const string STATE_SERVICE = 'augias.scheduler_state';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (! $container->has(self::STATE_SERVICE)) {
            return;
        }

        foreach ($container->getDefinitions() as $definition) {
            if ($definition->getClass() !== Schedule::class || $definition->hasMethodCall('stateful')) {
                continue;
            }

            $definition
                ->addMethodCall('stateful', [new Reference(self::STATE_SERVICE)], true)
                ->addMethodCall('processOnlyLastMissedRun', [true], true);
        }
    }
}
