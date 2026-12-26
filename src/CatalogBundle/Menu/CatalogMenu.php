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

namespace Augias\CatalogBundle\Menu;

use Augias\CoreBundle\Enum\Menu\MenuPriority;
use Augias\CoreBundle\Menu\SidebarSection;
use Knp\Menu\ItemInterface;
use SolidWorx\Platform\PlatformBundle\Attributes\Menu\MenuBuilder;

final class CatalogMenu
{
    #[MenuBuilder(name: 'sidebar', priority: MenuPriority::PRIORITY_CATALOG->value)]
    public function sidebar(ItemInterface $menu): void
    {
        // One line, leading to the goods and services. The categories they are
        // filed under - still the one list purchases share, see
        // CoreBundle\Entity\Category - are reached from that page: the child is
        // not drawn, it keeps the entry lit and leads the way back.
        $catalog = SidebarSection::Management->in($menu)->addChild(
            'catalog.menu.main',
            [
                'route' => '_catalog_index',
                'extras' => ['icon' => 'package'],
            ],
        );

        $catalog->addChild(
            'menu.top.categories',
            [
                'route' => '_categories_index',
                'extras' => ['icon' => 'category'],
            ],
        );
        $catalog->setDisplayChildren(false);
    }
}
