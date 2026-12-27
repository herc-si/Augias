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

namespace Augias\CoreBundle\Menu;

use Knp\Menu\ItemInterface;

/**
 * The headings of the sidebar. The entries under them are always in sight:
 * a quote or an invoice used to wait behind a dropdown, while the reports,
 * opened once a month, had a line of their own (26/12/2026).
 *
 * The bundles that own the entries add them, each through {@see self::in()};
 * a heading appears with its first entry, in the order the builders run.
 *
 * @see \Augias\CoreBundle\Enum\Menu\MenuPriority
 */
enum SidebarSection: string
{
    /** What came in, what went out and the bank: {@see IncomeAndExpensesMenu}. */
    case IncomeAndExpenses = 'menu.section.income_and_expenses';

    /** From the estimate to the money received, and the people it comes from. */
    case Sales = 'menu.section.sales';

    case Purchases = 'menu.section.purchases';

    case Management = 'menu.section.management';

    public function in(ItemInterface $menu): ItemInterface
    {
        return $menu->getChild($this->value) ?? $menu->addChild($this->value, ['extras' => ['heading' => true]]);
    }
}
