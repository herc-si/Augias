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

namespace Augias\AccountingBundle\Regime\Fr;

use Augias\AccountingBundle\Entity\AccountingPeriod;
use Augias\AccountingBundle\Enum\ActivityNature;
use Augias\AccountingBundle\Enum\DeclarationKind;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\PeriodType;
use Augias\AccountingBundle\Model\AccountingProfile;
use Augias\AccountingBundle\Model\DeclarationResult;
use Augias\AccountingBundle\Model\ThresholdSet;
use Augias\AccountingBundle\Model\TurnoverSummary;
use Augias\AccountingBundle\Regime\RegimeInterface;
use DateTimeImmutable;
use Override;

/**
 * A French liberal profession taxed on its profit (BNC, déclaration contrôlée,
 * form 2035): what came in and what went out, on the day the money moved.
 *
 * A self-employed nurse is on it: no micro-entreprise for them, their
 * contributions go to the URSSAF and their own pension fund and are assessed
 * on the profit. So nothing is computed on turnover here, and there is no
 * ceiling to watch.
 *
 * Both books are statutory, the expenses as much as the income, and are named
 * for what they hold rather than « purchase register »: see
 * {@see \Augias\AccountingBundle\Service\CompanyBooks::labelKey()}.
 *
 * @see \Augias\AccountingBundle\Tests\Regime\Fr\LiberalProfessionRegimeTest
 */
final readonly class LiberalProfessionRegime implements RegimeInterface
{
    public const string CODE = 'fr_bnc';

    public function code(): string
    {
        return self::CODE;
    }

    public function labelKey(): string
    {
        return 'accounting.regime.fr_bnc.label';
    }

    public function descriptionKey(): string
    {
        return 'accounting.regime.fr_bnc.description';
    }

    public function countryCode(): string
    {
        return 'FR';
    }

    public function issuedDocumentsAreFinal(): bool
    {
        return true;
    }

    /**
     * @return list<LedgerBook>
     */
    public function books(AccountingProfile $profile): array
    {
        return [LedgerBook::Revenue, LedgerBook::Purchase];
    }

    /**
     * @return list<ActivityNature>
     */
    public function activityNatures(): array
    {
        return [ActivityNature::ServicesBnc];
    }

    /**
     * Only how often the books are closed: nothing is declared on turnover.
     *
     * @return list<PeriodType>
     */
    public function declarationPeriodicities(): array
    {
        return [PeriodType::Month, PeriodType::Quarter];
    }

    /**
     * Care is exempt (CGI, art. 261, 4-1°). A profession that charges VAT
     * says so in the settings.
     */
    public function isVatExemptByDefault(): bool
    {
        return true;
    }

    public function filingUrl(): string
    {
        return 'https://www.impots.gouv.fr';
    }

    /**
     * @return list<DeclarationKind>
     */
    public function declarationKinds(): array
    {
        return [];
    }

    #[Override]
    public function thresholds(AccountingProfile $profile, DateTimeImmutable $on): ThresholdSet
    {
        return new ThresholdSet();
    }

    #[Override]
    public function calculate(
        TurnoverSummary $turnover,
        AccountingProfile $profile,
        AccountingPeriod $period,
    ): DeclarationResult {
        return new DeclarationResult(
            $turnover->total(),
            [],
            $profile->currencyCode,
            warnings: ['accounting.regime.fr_bnc.contributions_not_computed'],
        );
    }
}
