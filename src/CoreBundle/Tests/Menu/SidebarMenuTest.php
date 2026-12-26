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

namespace Augias\CoreBundle\Tests\Menu;

use Augias\CoreBundle\Menu\SidebarSection;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Knp\Menu\ItemInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Menu\Provider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use function array_keys;

/**
 * The sidebar is assembled from menu builders spread across eight bundles,
 * ordered only by a priority number each one declares on its own. Nothing about
 * that arrangement fails loudly when it goes wrong: a mistyped priority
 * reshuffles the navigation, and moves a heading with its first entry. This is
 * invisible in a unit test of any single bundle, which is why the assembled
 * result is asserted here.
 *
 * @see \Augias\CoreBundle\Enum\Menu\MenuPriority
 */
#[CoversClass(SidebarSection::class)]
final class SidebarMenuTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testTopLevelOrder(): void
    {
        self::assertSame(
            [
                'dashboard.title',
                SidebarSection::Sales->value,
                SidebarSection::Purchases->value,
                SidebarSection::Management->value,
                'menu.top.system',
            ],
            $this->names($this->sidebar()),
        );
    }

    /**
     * @param list<string> $entries
     */
    #[DataProvider('sections')]
    public function testEachHeadingHoldsItsEntriesInOrder(SidebarSection $section, array $entries): void
    {
        $heading = $this->sidebar()->getChild($section->value);

        self::assertInstanceOf(ItemInterface::class, $heading);
        self::assertNull($heading->getUri(), 'A heading leads nowhere.');
        self::assertTrue($heading->getExtra('heading'));
        self::assertSame($entries, $this->names($heading));
    }

    /**
     * @return iterable<string, array{SidebarSection, list<string>}>
     */
    public static function sections(): iterable
    {
        yield 'sales' => [
            SidebarSection::Sales,
            ['quote.menu.main', 'invoice.menu.main', 'credit_note.menu.main', 'payment.menu.main', 'client.menu.main'],
        ];

        yield 'purchases' => [SidebarSection::Purchases, ['bill.menu.main', 'supplier.menu.main']];

        yield 'management' => [
            SidebarSection::Management,
            ['catalog.menu.main', 'accounting.menu.main', 'report.menu'],
        ];
    }

    /**
     * The categories are reached from the catalogue they file, not from the
     * settings: kept behind its entry, which leads to the goods and services.
     */
    public function testCatalogueLeadsToItsItemsAndKeepsTheCategories(): void
    {
        $catalog = $this->sidebar()->getChild(SidebarSection::Management->value)?->getChild('catalog.menu.main');

        self::assertInstanceOf(ItemInterface::class, $catalog);
        self::assertNotNull($catalog->getUri());
        self::assertFalse($catalog->getDisplayChildren());
        self::assertSame(['menu.top.categories'], $this->names($catalog));
    }

    /**
     * What sets things up is one line, leading to a page that lists it all.
     */
    public function testTheSettingsAreOneLineAtTheFoot(): void
    {
        $settings = $this->sidebar()->getChild('menu.top.system');

        self::assertInstanceOf(ItemInterface::class, $settings);
        self::assertTrue($settings->getExtra('foot'));
        self::assertNotNull($settings->getUri());
        self::assertFalse($settings->getDisplayChildren());
        self::assertContains('menu.top.users', $this->names($settings));
        self::assertNotContains('menu.top.categories', $this->names($settings));
    }

    private function sidebar(): ItemInterface
    {
        $provider = self::getContainer()->get(Provider::class);
        self::assertInstanceOf(Provider::class, $provider);

        return $provider->get('sidebar');
    }

    /**
     * @return list<string>
     */
    private function names(ItemInterface $item): array
    {
        return array_keys($item->getChildren());
    }
}
