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

namespace Augias\ElectronicInvoicingBundle\Enum;

use Augias\SettingsBundle\SystemConfig;

/**
 * The sales e-reporting declares because no electronic invoice does. Each is
 * switched on by the company on its own: a seller to private individuals has
 * not asked for its sales abroad to be declared, nor the reverse.
 */
enum ReportedSales: string
{
    case PrivateIndividuals = 'private';

    case BusinessesAbroad = 'abroad';

    /**
     * Not a sale: what the company bought from businesses abroad, which it
     * declares as the buyer. Switched on apart from the sales abroad.
     */
    case PurchasesAbroad = 'purchases_abroad';

    /** The setting that holds the day it was switched on. */
    public function settingPath(): string
    {
        return match ($this) {
            self::PrivateIndividuals => SystemConfig::EREPORTING_SINCE_CONFIG_PATH,
            self::BusinessesAbroad => SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH,
            self::PurchasesAbroad => SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH,
        };
    }
}
