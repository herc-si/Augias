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

namespace Augias\AccountingBundle\Enum;

/**
 * Where an entry of a liberal profession's books goes on the French form 2035,
 * which declares the profit of a year line by line.
 *
 * Lines and boxes read on the 2035-A-SD of 2026 (income of 2025), what goes in
 * each in the « Guide fiscal 2035 » the management associations publish for
 * the health professions (28/12/2026). A line moved by a later form is changed
 * here and nowhere else; what is stored is what the money was for.
 *
 * Three headings are on no line: they are kept in the books because the money
 * did move on the professional account, and left out of the profit.
 */
enum TaxHeading: string
{
    case Receipts = 'receipts';

    case FinancialIncome = 'financial_income';

    case OtherGains = 'other_gains';

    /** Own money paid in, a loan received: not income. */
    case Contribution = 'contribution';

    /** Paid on to a colleague standing in: taken off the receipts, not an expense. */
    case FeesPassedOn = 'fees_passed_on';

    case Purchases = 'purchases';

    case SocialContributions = 'social_contributions';

    case DeductibleCsg = 'deductible_csg';

    case Madelin = 'madelin';

    case RetirementPlan = 'retirement_plan';

    case Vehicle = 'vehicle';

    case Travel = 'travel';

    case Rent = 'rent';

    case CollaborationFee = 'collaboration_fee';

    case EquipmentRental = 'equipment_rental';

    case Energy = 'energy';

    case Maintenance = 'maintenance';

    case SmallEquipment = 'small_equipment';

    case Insurance = 'insurance';

    case Fees = 'fees';

    case Office = 'office';

    case Dues = 'dues';

    case Reception = 'reception';

    case OtherManagement = 'other_management';

    case BusinessPropertyTax = 'business_property_tax';

    case OtherTaxes = 'other_taxes';

    case FinancialCosts = 'financial_costs';

    case LegalCosts = 'legal_costs';

    case TemporaryStaff = 'temporary_staff';

    case Salaries = 'salaries';

    case PayrollCharges = 'payroll_charges';

    case Losses = 'losses';

    /** Equipment above 500 € before tax: written off over years, line 41. */
    case FixedAsset = 'fixed_asset';

    /** Money taken for oneself, income tax, a loan's capital, the CSG that is not deductible. */
    case Personal = 'personal';

    /**
     * The headings an entry of a book may take, the everyday ones first.
     *
     * @return list<self>
     */
    public static function forBook(LedgerBook $book): array
    {
        $income = [self::Receipts, self::OtherGains, self::FinancialIncome, self::Contribution];

        return $book === LedgerBook::Revenue
            ? $income
            : array_values(array_filter(self::cases(), static fn (self $heading): bool => ! in_array($heading, $income, true)));
    }

    public function translationKey(): string
    {
        return 'accounting.heading.' . $this->value;
    }

    /** The line of the 2035-A, or null for what is not on it. */
    public function line(): ?int
    {
        return match ($this) {
            self::Receipts => 1,
            self::FeesPassedOn => 3,
            self::FinancialIncome => 5,
            self::OtherGains => 6,
            self::Purchases => 8,
            self::Salaries => 9,
            self::PayrollCharges => 10,
            self::BusinessPropertyTax => 12,
            self::OtherTaxes => 13,
            self::DeductibleCsg => 14,
            self::Rent => 15,
            self::CollaborationFee, self::EquipmentRental => 16,
            self::Maintenance => 17,
            self::TemporaryStaff => 18,
            self::SmallEquipment => 19,
            self::Energy => 20,
            self::Fees => 21,
            self::Insurance => 22,
            self::Vehicle => 23,
            self::Travel => 24,
            self::SocialContributions, self::Madelin, self::RetirementPlan => 25,
            self::Reception => 26,
            self::Office => 27,
            self::LegalCosts => 28,
            self::Dues => 29,
            self::OtherManagement => 30,
            self::FinancialCosts => 31,
            self::Losses => 32,
            self::Contribution, self::FixedAsset, self::Personal => null,
        };
    }

    /** Neither earned nor spent by the activity: money that only passed through its account. */
    public function isOutsideTheActivity(): bool
    {
        return $this === self::Contribution || $this === self::Personal;
    }

    /** The account of the French chart it is shown on in a FEC. */
    public function account(): string
    {
        return match ($this) {
            self::Receipts => '706',
            self::FinancialIncome => '768',
            self::OtherGains => '758',
            self::Contribution, self::Personal => '108',
            self::FeesPassedOn, self::Fees => '622',
            self::Purchases => '602',
            self::SocialContributions, self::Madelin, self::RetirementPlan => '646',
            self::Vehicle, self::Travel, self::Reception => '625',
            self::Rent, self::CollaborationFee, self::EquipmentRental => '613',
            self::Energy, self::SmallEquipment, self::Office => '606',
            self::Maintenance => '615',
            self::Insurance => '616',
            self::Dues, self::OtherManagement => '628',
            self::BusinessPropertyTax, self::OtherTaxes, self::DeductibleCsg => '637',
            self::FinancialCosts => '661',
            self::LegalCosts => '622',
            self::TemporaryStaff => '621',
            self::Salaries => '641',
            self::PayrollCharges => '645',
            self::Losses => '658',
            self::FixedAsset => '218',
        };
    }
}
