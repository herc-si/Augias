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

namespace Augias\DataGridBundle\Tests\GridBuilder\Formatter;

use Augias\DataGridBundle\GridBuilder\Column\CurrencyColumn;
use Augias\DataGridBundle\GridBuilder\Formatter\CurrencyFormatter;
use Augias\SettingsBundle\SystemConfig;
use Locale;
use Mockery as M;
use Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyFormatter::class)]
final class CurrencyFormatterTest extends TestCase
{
    use M\Adapter\Phpunit\MockeryPHPUnitIntegration;

    public function testFormat(): void
    {
        $config = M::mock(SystemConfig::class);
        $config->expects()
            ->getCurrency()
            ->andReturn(new Currency('USD'))
            ->times(4);

        $formatter = new CurrencyFormatter($config);
        $before = Locale::getDefault();
        Locale::setDefault('en_US');

        self::assertSame('US Dollar', $formatter->format(CurrencyColumn::new('currency'), 'USD'));
        self::assertSame('Euro', $formatter->format(CurrencyColumn::new('currency'), 'EUR'));

        // The same service, for the next person: the language of the page,
        // not the one it was built under.
        Locale::setDefault('fr_FR');

        self::assertSame('dollar des États-Unis', $formatter->format(CurrencyColumn::new('currency'), 'USD'));
        self::assertSame('euro', $formatter->format(CurrencyColumn::new('currency'), 'EUR'));

        Locale::setDefault($before);
    }
}
