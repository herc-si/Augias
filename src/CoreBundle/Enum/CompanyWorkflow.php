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

namespace Augias\CoreBundle\Enum;

/**
 * How a company works day to day, which decides what the menu, the home page
 * and the « create » button put first.
 */
enum CompanyWorkflow: string
{
    /** It invoices its clients: everything starts from a document. */
    case Invoicing = 'invoicing';

    /**
     * It is paid without invoicing — a nurse, by the health insurance: it
     * starts from the money that came in and went out. Invoices stay, a step
     * behind, for the few it makes.
     */
    case IncomeAndExpenses = 'income_and_expenses';

    public function translationKey(): string
    {
        return 'company.workflow.' . $this->value;
    }

    /**
     * @return array<string, string> translation key => value, for form choices
     */
    public static function choices(): array
    {
        $choices = [];

        foreach (self::cases() as $case) {
            $choices[$case->translationKey()] = $case->value;
        }

        return $choices;
    }
}
