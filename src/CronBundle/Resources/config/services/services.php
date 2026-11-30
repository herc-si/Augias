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

use Augias\CronBundle\AugiasCronBundle;
use Augias\CronBundle\DependencyInjection\Compiler\StatefulSchedulePass;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $services = $containerConfigurator->services();

    $services->defaults()
        ->autoconfigure()
        ->autowire()
        ->private()
    ;

    $services
        ->load(AugiasCronBundle::NAMESPACE . '\\', dirname(__DIR__, 3))
        ->exclude(dirname(__DIR__, 3) . '/{DependencyInjection,Entity,Resources,Tests}');

    // Where each schedule records the last run it handled: next to the
    // configuration, on the instance's own volume, not in the cache. A
    // container's cache can live in memory and is rebuilt with every image;
    // this has to outlive both. See StatefulSchedulePass.
    $services
        ->set(StatefulSchedulePass::STATE_SERVICE, FilesystemAdapter::class)
        ->args(['', 0, '%env(AUGIAS_CONFIG_DIR)%/scheduler']);
};
