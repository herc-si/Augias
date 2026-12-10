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

namespace Augias\AccountingBundle\Dashboard;

use Augias\AccountingBundle\Report\SalesAndPurchases;
use Augias\DashboardBundle\Attribute\AsDashboardWidget;
use Augias\DashboardBundle\Enum\WidgetWidth;
use Augias\DashboardBundle\Enum\WidgetZone;
use Augias\DashboardBundle\Widgets\WidgetInterface;
use Augias\UserBundle\Security\RouteAccess;
use Psr\Clock\ClockInterface;

/**
 * The year so far in three figures: what came in, what went out, what is
 * left. On a cash basis, as the books of a micro-entreprise; the reports
 * page has the months, and the invoiced basis.
 */
#[AsDashboardWidget(
    id: 'sales_and_purchases',
    label: 'dashboard.widget.sales_and_purchases',
    icon: 'tabler:arrows-exchange',
    zone: WidgetZone::LeftColumn,
    // Just under the tiles: the first question of the year, after « who owes me ».
    priority: 140,
    width: WidgetWidth::Full,
)]
final readonly class SalesAndPurchasesWidget implements WidgetInterface
{
    public function __construct(
        private SalesAndPurchases $report,
        private ClockInterface $clock,
        private RouteAccess $routeAccess,
    ) {
    }

    public function supports(): bool
    {
        // The figures include the purchases: shown to whoever may open the report.
        return $this->routeAccess->allows('_reports_balance');
    }

    public function getData(): array
    {
        $year = (int) $this->clock->now()->format('Y');

        return [
            'year' => $year,
            'tables' => $this->report->forYear($year, SalesAndPurchases::CASH),
        ];
    }

    public function getTemplate(): string
    {
        return '@AugiasAccounting/Widget/sales_and_purchases.html.twig';
    }
}
