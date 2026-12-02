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

namespace Augias\CatalogBundle\Tests\DataGrid;

use Augias\CatalogBundle\DataGrid\ProductGrid;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Formatter\StatusFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The « Active » column printed « 1 » for an active item and nothing for an
 * inactive one (02/12/2026): it now says yes or no.
 */
#[CoversClass(ProductGrid::class)]
final class ProductGridTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{bool, string, string}>
     */
    public static function activeValues(): iterable
    {
        yield 'active' => [true, 'Oui', 'status-success'];
        yield 'inactive' => [false, 'Non', 'status-secondary'];
    }

    #[DataProvider('activeValues')]
    public function testTheActiveColumnSaysYesOrNo(bool $active, string $label, string $class): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale('fr');

        $column = $this->column('active');
        $html = new StatusFormatter($translator)->format($column, $column->getFormatValue()($active, null));

        self::assertStringContainsString('>' . $label . '<', $html);
        self::assertStringContainsString($class, $html);
    }

    private function column(string $field): Column
    {
        foreach (new ProductGrid()->columns() as $column) {
            if ($column->getField() === $field) {
                return $column;
            }
        }

        self::fail(sprintf('No "%s" column.', $field));
    }
}
