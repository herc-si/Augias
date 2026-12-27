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

namespace Augias\DashboardBundle\Checklist\Items;

use Augias\AccountingBundle\Repository\BankTransactionRepository;
use Augias\CoreBundle\Company\CurrentWorkflow;
use Augias\DashboardBundle\Checklist\ChecklistItemInterface;

/**
 * Where a company paid without invoicing starts: the money that moved.
 */
final readonly class ImportBankStatementItem implements ChecklistItemInterface
{
    public function __construct(
        private CurrentWorkflow $workflow,
        private BankTransactionRepository $bankTransactions,
    ) {
    }

    public function getName(): string
    {
        return 'dashboard.checklist.import_bank_statement.name';
    }

    public function getDescription(): string
    {
        return 'dashboard.checklist.import_bank_statement.description';
    }

    public function getIcon(): string
    {
        return 'tabler:building-bank';
    }

    public function getRoute(): string
    {
        return '_accounting_bank';
    }

    public function getPriority(): int
    {
        return -200;
    }

    public function active(): bool
    {
        return $this->workflow->isIncomeAndExpenses();
    }

    public function isComplete(): bool
    {
        return $this->bankTransactions->count([]) > 0;
    }
}
