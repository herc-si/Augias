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

namespace Augias\CoreBundle\Billing;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Enum\ActivityNature;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\SettingsBundle\SystemConfig;

/**
 * What a new document line sells when nothing says otherwise: what the
 * company mainly does. Goods for a shop, a service for everyone else, as
 * every line was before the choice existed (13/12/2026: a shop's lines all
 * started as services). A product from the catalogue brings its own.
 */
final readonly class DefaultSupplyType
{
    public function __construct(
        private SystemConfig $systemConfig,
    ) {
    }

    public function __invoke(): SupplyType
    {
        return ActivityNature::tryFrom((string) $this->systemConfig->get(AccountingSettings::PRIMARY_ACTIVITY))?->isSaleOfGoods() === true
            ? SupplyType::Goods
            : SupplyType::Services;
    }
}
