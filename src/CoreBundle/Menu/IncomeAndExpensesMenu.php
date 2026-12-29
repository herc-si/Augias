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

use Augias\CoreBundle\Company\CurrentWorkflow;
use Augias\CoreBundle\Enum\Menu\MenuPriority;
use Augias\CoreBundle\Icon;
use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;

/**
 * The sidebar of a company that is paid without invoicing: what came in, what
 * went out and the bank first; its few invoices behind one entry that opens.
 *
 * Runs once every other builder has, on what they added: the entries stay
 * theirs, with their routes and their plan, and only change places. What such
 * a company has no use for, quotes and the catalogue, is left out of the menu;
 * the pages stay.
 *
 * @see \Augias\CoreBundle\Tests\Menu\SidebarMenuTest
 */
final readonly class IncomeAndExpensesMenu
{
    private const array BOOKS = [
        'accounting.book.revenue' => 'cash',
        'accounting.book.purchase' => 'wallet',
        'accounting.book.expense' => 'wallet',
    ];

    private const array INVOICING = ['invoice.menu.main', 'credit_note.menu.main', 'payment.menu.main', 'client.menu.main', 'client.intervention.plural'];

    public function __construct(
        private CurrentWorkflow $workflow,
    ) {
    }

    #[MenuBuilder(name: 'sidebar', priority: MenuPriority::PRIORITY_INCOME_AND_EXPENSES->value)]
    public function sidebar(ItemInterface $menu): void
    {
        if (! $this->workflow->isIncomeAndExpenses()) {
            return;
        }

        $sales = $menu->getChild(SidebarSection::Sales->value);
        $purchases = $menu->getChild(SidebarSection::Purchases->value);
        $management = $menu->getChild(SidebarSection::Management->value);
        $settings = $menu->getChild('menu.top.system');
        $accounting = $management?->getChild('accounting.menu.main');

        foreach ([$sales, $purchases, $management, $settings] as $section) {
            if ($section instanceof ItemInterface) {
                $menu->removeChild($section);
            }
        }

        $daily = SidebarSection::IncomeAndExpenses->in($menu);

        foreach (self::BOOKS as $book => $icon) {
            self::move($accounting, $book, $daily)?->setExtra('icon', $icon);
        }

        self::move($purchases, 'bill.menu.main', $daily);
        self::move($accounting, 'accounting.menu.bank', $daily);

        $behind = SidebarSection::Management->in($menu);
        $invoicing = $behind->addChild('menu.invoicing', ['extras' => ['icon' => Icon::INVOICE]]);

        foreach (self::INVOICING as $entry) {
            self::move($sales, $entry, $invoicing);
        }

        self::move($purchases, 'supplier.menu.main', $behind);
        self::move($management, 'accounting.menu.main', $behind);
        self::move($management, 'report.menu', $behind);

        if ($settings instanceof ItemInterface) {
            $menu->addChild($settings);
        }
    }

    private static function move(?ItemInterface $from, string $name, ItemInterface $to): ?ItemInterface
    {
        $entry = $from?->getChild($name);

        if (! $entry instanceof ItemInterface) {
            return null;
        }

        $from->removeChild($entry);

        return $to->addChild($entry);
    }
}
