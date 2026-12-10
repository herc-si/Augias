<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Augias\AccountingBundle\Action\Report\SalesAndPurchases;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * A tab of the reports page, under its address rather than the books'.
 */
return static function (RoutingConfigurator $routingConfigurator): void {
    $routingConfigurator
        ->add('_reports_balance_export', '/invoices/reports/sales-and-purchases.csv')
        ->controller(SalesAndPurchases::class)
        ->defaults(['_format' => 'csv'])
        ->methods(['GET']);

    $routingConfigurator
        ->add('_reports_balance', '/invoices/reports/sales-and-purchases')
        ->controller(SalesAndPurchases::class)
        ->methods(['GET']);
};
