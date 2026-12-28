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

use Augias\AccountingBundle\Enum\BankTransactionStatus;
use Augias\AccountingBundle\Report\SalesAndPurchases;
use Augias\AccountingBundle\Repository\BankTransactionRepository;
use Augias\CoreBundle\Company\CurrentWorkflow;
use Augias\DashboardBundle\Attribute\AsDashboardWidget;
use Augias\DashboardBundle\Enum\WidgetWidth;
use Augias\DashboardBundle\Enum\WidgetZone;
use Augias\DashboardBundle\Widgets\DefaultCurrency;
use Augias\DashboardBundle\Widgets\WidgetInterface;
use Augias\UserBundle\Security\RouteAccess;
use Brick\Math\BigInteger;
use Psr\Clock\ClockInterface;

/**
 * The month of a company paid without invoicing: what came in, what went out,
 * what is left, and the lines of the bank still to sort. In the place of the
 * tiles about invoices.
 */
#[AsDashboardWidget(
    id: 'income_and_expenses',
    label: 'dashboard.widget.income_and_expenses',
    icon: 'tabler:wallet',
    zone: WidgetZone::Top,
    priority: 250,
    width: WidgetWidth::Full,
)]
final readonly class IncomeAndExpensesWidget implements WidgetInterface
{
    public function __construct(
        private CurrentWorkflow $workflow,
        private SalesAndPurchases $report,
        private BankTransactionRepository $bankTransactions,
        private ClockInterface $clock,
        private RouteAccess $routeAccess,
        private DefaultCurrency $defaultCurrency,
    ) {
    }

    public function supports(): bool
    {
        return $this->workflow->isIncomeAndExpenses() && $this->routeAccess->allows('_reports_balance');
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        $now = $this->clock->now();
        $month = (int) $now->format('n');
        $income = $expenses = $left = [];

        foreach ($this->report->forYear((int) $now->format('Y'), SalesAndPurchases::CASH) as $currency => $table) {
            $row = $table['months'][$month];
            $income[$currency] = $row['sales'];
            // With what Stripe kept: it is not in the bank account either.
            $expenses[$currency] = $row['purchases']->plus($row['fees']);
            $left[$currency] = $row['sales']->minus($expenses[$currency]);
        }

        return [
            'income' => $income,
            'expenses' => $expenses,
            'left' => $left,
            'inTheRed' => array_any($left, static fn (BigInteger $amount): bool => $amount->isNegative()),
            'toSort' => $this->bankTransactions->count(['status' => BankTransactionStatus::Unmatched]),
            'defaultCurrency' => $this->defaultCurrency->code(),
        ];
    }

    public function getTemplate(): string
    {
        return '@AugiasAccounting/Widget/income_and_expenses.html.twig';
    }
}
