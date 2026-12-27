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

namespace Augias\CoreBundle\Company;

use Augias\CoreBundle\Enum\CompanyWorkflow;
use Augias\SettingsBundle\SystemConfig;
use Symfony\Component\Uid\Ulid;
use Twig\Attribute\AsTwigFunction;

/**
 * How the open company works. Outside any company the setting read would be
 * the first company's, so the question is not asked there.
 *
 * @see \Augias\CoreBundle\Tests\Menu\SidebarMenuTest
 */
final readonly class CurrentWorkflow
{
    public function __construct(
        private CompanySelector $companySelector,
        private SystemConfig $systemConfig,
    ) {
    }

    public function get(): CompanyWorkflow
    {
        if (! $this->companySelector->getCompany() instanceof Ulid) {
            return CompanyWorkflow::Invoicing;
        }

        return CompanyWorkflow::tryFrom((string) $this->systemConfig->get(SystemConfig::WORKFLOW_CONFIG_PATH)) ?? CompanyWorkflow::Invoicing;
    }

    /**
     * `income_and_expenses()`: whether income and expenses come first, and
     * invoices behind them.
     */
    #[AsTwigFunction('income_and_expenses')]
    public function isIncomeAndExpenses(): bool
    {
        return $this->get() === CompanyWorkflow::IncomeAndExpenses;
    }
}
