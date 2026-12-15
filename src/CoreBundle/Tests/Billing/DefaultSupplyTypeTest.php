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

namespace Augias\CoreBundle\Tests\Billing;

use Augias\AccountingBundle\AccountingSettings;
use Augias\CoreBundle\Billing\DefaultSupplyType;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\SettingsBundle\SystemConfig;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A new line sells what the company mainly does: a service for an IT
 * consultant, goods for a shop (13/12/2026).
 */
#[CoversClass(DefaultSupplyType::class)]
final class DefaultSupplyTypeTest extends LiveComponentTest
{
    public function testANewLineSellsWhatTheCompanyMainlyDoes(): void
    {
        $default = self::getContainer()->get(DefaultSupplyType::class);
        $config = self::getContainer()->get(SystemConfig::class);
        self::assertInstanceOf(DefaultSupplyType::class, $default);
        self::assertInstanceOf(SystemConfig::class, $config);

        self::assertSame(SupplyType::Services, $default());

        $config->set(AccountingSettings::PRIMARY_ACTIVITY, 'sale_of_goods');
        self::assertSame(SupplyType::Goods, $default());

        $config->set(AccountingSettings::PRIMARY_ACTIVITY, 'services_bnc');
        self::assertSame(SupplyType::Services, $default());
    }
}
