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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Augias\CoreBundle\Twig\TemplateEscapingStrategy;

return App::config([
    'twig' => [
        'debug' => param('kernel.debug'),
        'strict_variables' => param('kernel.debug'),
        'file_name_pattern' => '*.twig',
        'autoescape_service' => TemplateEscapingStrategy::class,
        'autoescape_service_method' => 'guess',
        'globals' => [
            // Where "contact support" leads on the hosted service's pages.
            // Empty, those links are left out.
            'saas_support_url' => '%env(AUGIAS_SAAS_SUPPORT_URL)%',
            // Where to write when the phone and the backup codes are both
            // lost. Empty, the sign-in code page doesn't mention it.
            'saas_support_email' => '%env(AUGIAS_SAAS_SUPPORT_EMAIL)%',
        ],
        'form_themes' => [
            '@AugiasNotification/Form/fields.html.twig',
            '@AugiasCore/Form/fields.html.twig',
            '@AugiasDataGrid/Form/fields.html.twig',
        ],
    ],
]);
