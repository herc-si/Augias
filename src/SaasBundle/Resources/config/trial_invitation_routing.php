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

use Augias\SaasBundle\Action\TrialInvitationAction;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routingConfigurator): void {
    $routingConfigurator->add('saas_trial_invitation', '/try/{code}')
        ->controller(TrialInvitationAction::class)
        ->requirements(['code' => '[1-9A-HJ-NP-Za-km-z]{20}'])
        // Reached before any company exists, often before any account.
        ->defaults(['_company_scope' => false])
        ->methods(['GET']);
};
