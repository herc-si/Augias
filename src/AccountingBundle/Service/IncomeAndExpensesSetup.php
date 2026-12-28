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

namespace Augias\AccountingBundle\Service;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Regime\Fr\LiberalProfessionRegime;
use Augias\CoreBundle\Enum\CompanyWorkflow;
use Augias\CoreBundle\Enum\VatExemptGround;
use Augias\SettingsBundle\SystemConfig;

/**
 * A new company of a health professional: income and expenses first, and the
 * books they are written in open from the start — without a regime there are
 * none. Its care is exempt from VAT, so no VAT is charged by default.
 *
 * For the company selected.
 *
 * @see \Augias\UserBundle\Tests\Functional\SetupJourneyTest
 */
final readonly class IncomeAndExpensesSetup
{
    public function __construct(
        private SystemConfig $systemConfig,
    ) {
    }

    public function apply(): void
    {
        $this->systemConfig->set(SystemConfig::WORKFLOW_CONFIG_PATH, CompanyWorkflow::IncomeAndExpenses->value);
        $this->systemConfig->set(AccountingSettings::REGIME, LiberalProfessionRegime::CODE);
        $this->systemConfig->set(AccountingSettings::VAT_EXEMPT, '1');
        $this->systemConfig->set(AccountingSettings::VAT_EXEMPT_GROUND, VatExemptGround::Care->value);
        $this->systemConfig->set(AccountingSettings::VAT_EXEMPT_MENTION, VatExemptGround::Care->mention());
    }
}
