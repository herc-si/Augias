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

namespace Augias\InvoiceBundle\Menu;

use Augias\CoreBundle\Enum\Menu\MenuPriority;
use Augias\CoreBundle\Menu\SidebarSection;
use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;

final class ReportMenu
{
    #[MenuBuilder(name: 'sidebar', priority: MenuPriority::PRIORITY_REPORT->value)]
    public function sidebar(ItemInterface $menu): void
    {
        SidebarSection::Management->in($menu)->addChild(
            'report.menu',
            [
                'route' => '_reports',
                // Tabs of the same page, under other routes: no way back to show on them.
                'extras' => ['icon' => 'chart-bar', 'tabs' => ['_reports_balance']],
            ],
        );
    }
}
