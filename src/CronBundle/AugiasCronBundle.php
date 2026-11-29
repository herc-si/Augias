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

namespace Augias\CronBundle;

use Augias\CronBundle\DependencyInjection\Compiler\StatefulSchedulePass;
use Override;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class AugiasCronBundle extends Bundle
{
    public const NAMESPACE = __NAMESPACE__;

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // After FrameworkBundle's AddScheduleMessengerPass, which builds the
        // schedules out of the #[AsCronTask] attributes.
        $container->addCompilerPass(new StatefulSchedulePass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);
    }
}
