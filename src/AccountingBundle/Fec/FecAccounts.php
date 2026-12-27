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

namespace Augias\AccountingBundle\Fec;

use Augias\AccountingBundle\Enum\ActivityNature;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\SettlementMethod;
use Augias\AccountingBundle\Enum\TaxHeading;

/**
 * The accounts of the French chart (PCG) the books' entries are shown on.
 *
 * Augias keeps single-entry books — what came in, what went out. The FEC is
 * double-entry, so each entry is laid out on the few accounts it plainly
 * moves: the bank or the till on one side; the sale, the purchase or the
 * expense, and the VAT, on the other. The notice that goes with the file
 * says so, account by account.
 */
final class FecAccounts
{
    public const array LABELS = [
        '108' => 'Compte de l\'exploitant',
        '218' => 'Autres immobilisations corporelles',
        '512' => 'Banque',
        '530' => 'Caisse',
        '602' => 'Achats stockés - Autres approvisionnements',
        '604' => 'Achats de prestations de services',
        '606' => 'Achats non stockés de matière et fournitures',
        '607' => 'Achats de marchandises',
        '613' => 'Locations',
        '615' => 'Entretien et réparations',
        '616' => 'Primes d\'assurances',
        '621' => 'Personnel extérieur à l\'entreprise',
        '622' => 'Rémunérations d\'intermédiaires et honoraires',
        '625' => 'Déplacements, missions et réceptions',
        '628' => 'Charges diverses',
        '637' => 'Autres impôts, taxes et versements assimilés',
        '641' => 'Rémunérations du personnel',
        '645' => 'Charges de sécurité sociale et de prévoyance',
        '646' => 'Cotisations sociales personnelles de l\'exploitant',
        '658' => 'Charges diverses de gestion courante',
        '661' => 'Charges d\'intérêts',
        '706' => 'Prestations de services',
        '707' => 'Ventes de marchandises',
        '758' => 'Produits divers de gestion courante',
        '768' => 'Autres produits financiers',
        '44566' => 'TVA déductible sur autres biens et services',
        '44571' => 'TVA collectée',
    ];

    public static function treasury(?SettlementMethod $method): string
    {
        return SettlementMethod::Cash === $method ? '530' : '512';
    }

    /**
     * The account a receipt, a purchase or an expense is taken to.
     */
    public static function counterpart(LedgerBook $book, ?ActivityNature $nature, ?TaxHeading $heading = null): string
    {
        return $heading?->account() ?? match ($book) {
            LedgerBook::Revenue => ActivityNature::SaleOfGoods === $nature ? '707' : '706',
            LedgerBook::Purchase => null === $nature || ActivityNature::SaleOfGoods === $nature ? '607' : '604',
            default => '628',
        };
    }

    public static function vat(LedgerBook $book): string
    {
        return LedgerBook::Revenue === $book ? '44571' : '44566';
    }

    public static function label(string $account): string
    {
        return self::LABELS[$account] ?? $account;
    }
}
