<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Augias\CoreBundle\Doctrine\Filter\ArchivableFilter;
use Augias\CoreBundle\Doctrine\Filter\CompanyFilter;
use Augias\CoreBundle\Doctrine\Function\SearchableFunction;
use Augias\CoreBundle\Doctrine\Function\ToNumberFunction;
use Augias\CoreBundle\Doctrine\Type\BigIntegerType;
use Augias\CoreBundle\Doctrine\Type\QuantityType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

return App::config([
    'doctrine' => [
        'dbal' => [
            'connections' => [
                'default' => [
                    'url' => env('AUGIAS_DATABASE_URL')->resolve(),
                    // No hardcoded server_version: it forces the platform for every driver
                    // (e.g. MariaDB was detected as plain MySQL, breaking schema introspection
                    // and the doctrine/migrations metadata check). DBAL detects the server
                    // version at runtime, and SQLite does not need one at all.
                    'charset' => 'UTF8',
                ],
            ],
            'types' => [
                BigIntegerType::NAME => [
                    'class' => BigIntegerType::class,
                ],
                QuantityType::NAME => [
                    'class' => QuantityType::class,
                ],
            ],
        ],
        'orm' => [
            'entity_managers' => [
                'default' => [
                    'auto_mapping' => true,
                    'validate_xml_mapping' => true,
                    'identity_generation_preferences' => [
                        PostgreSQLPlatform::class => 'identity',
                    ],
                    'dql' => [
                        'string_functions' => [
                            'searchable' => SearchableFunction::class,
                            'to_number' => ToNumberFunction::class,
                        ],
                    ],
                    'filters' => [
                        'company' => [
                            'class' => CompanyFilter::class,
                            'enabled' => true,
                        ],
                        'archivable' => [
                            'class' => ArchivableFilter::class,
                            'enabled' => true,
                        ],
                    ],
                    'mappings' => [
                        'payum' => [
                            'is_bundle' => false,
                            'type' => 'xml',
                            'dir' => param('kernel.project_dir') . '/vendor/payum/core/Payum/Core/Bridge/Doctrine/Resources/mapping',
                            'prefix' => 'Payum\Core\Model',
                        ],
                    ],
                ],
            ],
        ],
    ],
]);
