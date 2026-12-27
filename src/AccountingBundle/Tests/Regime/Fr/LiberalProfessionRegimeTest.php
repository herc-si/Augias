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

namespace Augias\AccountingBundle\Tests\Regime\Fr;

use Augias\AccountingBundle\Enum\ActivityNature;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\PeriodType;
use Augias\AccountingBundle\Model\AccountingProfile;
use Augias\AccountingBundle\Regime\Fr\LiberalProfessionRegime;
use Augias\AccountingBundle\Regime\Fr\MicroEntrepriseRegime;
use Augias\AccountingBundle\Regime\RegimeRegistry;
use Augias\AccountingBundle\Service\CompanyBooks;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LiberalProfessionRegime::class)]
#[CoversClass(CompanyBooks::class)]
final class LiberalProfessionRegimeTest extends TestCase
{
    public function testNothingIsComputedOnTurnover(): void
    {
        $regime = new LiberalProfessionRegime();

        self::assertSame([], $regime->declarationKinds());
        self::assertCount(0, $regime->thresholds($this->profile(LiberalProfessionRegime::CODE), new DateTimeImmutable('2026-12-31')));
        self::assertTrue($regime->isVatExemptByDefault());
    }

    /**
     * One book for the income, one for the expenses: a second one beside it
     * would only split them.
     */
    public function testItKeepsOneBookOfExpensesUnderItsOwnName(): void
    {
        $books = new CompanyBooks(new RegimeRegistry([new LiberalProfessionRegime()]));
        $profile = $this->profile(LiberalProfessionRegime::CODE);

        self::assertSame([LedgerBook::Revenue, LedgerBook::Purchase], $books->all($profile));
        self::assertSame('accounting.book.expenses_bnc', $books->labelKey($profile, LedgerBook::Purchase));
        self::assertSame('accounting.entry.add_expense_bnc', $books->addLabelKey($profile, LedgerBook::Purchase));
        self::assertSame('accounting.book.purchase', $books->labelKey($this->profile(MicroEntrepriseRegime::CODE), LedgerBook::Purchase));
    }

    private function profile(string $regime): AccountingProfile
    {
        return new AccountingProfile(
            regimeCode: $regime,
            vatExempt: true,
            vatExemptMention: '',
            activityStartDate: null,
            primaryActivity: ActivityNature::ServicesBnc,
            declarationPeriodicity: PeriodType::Quarter,
            vatPeriodicity: null,
            fiscalYearStartMonth: 1,
            currencyCode: 'EUR',
        );
    }
}
