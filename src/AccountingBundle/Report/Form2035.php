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

namespace Augias\AccountingBundle\Report;

use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\TaxHeading;
use Augias\AccountingBundle\Repository\LedgerEntryRepository;
use Augias\CoreBundle\Entity\Company;
use Brick\Math\BigInteger;
use DateTimeImmutable;

/**
 * A calendar year of a liberal profession's books, laid out on the lines of
 * the French form 2035-A.
 *
 * What was received and paid, no more: writing equipment off, the private
 * share of a car or a telephone and the other corrections of the 2035-B are
 * the declarant's. Entries with no heading are counted apart rather than
 * dropped into « other »: the total is not right until they are filed.
 *
 * @see \Augias\AccountingBundle\Tests\Report\Form2035Test
 */
final readonly class Form2035
{
    /** Lines the form adds up in one box: box => lines. */
    private const array SUBTOTALS = ['BH' => [17, 22], 'BJ' => [23, 24], 'BK' => [25, 25], 'BM' => [26, 30]];

    /** The box each line that has one of its own is entered in. */
    private const array BOXES = [
        1 => 'AA', 3 => 'AC', 5 => 'AE', 6 => 'AF', 8 => 'BA', 9 => 'BB', 10 => 'BC', 12 => 'JY', 13 => 'BS',
        14 => 'BV', 15 => 'BF', 16 => 'BG', 29 => 'BY', 31 => 'BN', 32 => 'BP',
    ];

    /** The part of a line the form also asks for on its own. */
    private const array PARTS = [
        'BW' => TaxHeading::CollaborationFee,
        'BT' => TaxHeading::SocialContributions,
        'BZ' => TaxHeading::Madelin,
        'BU' => TaxHeading::RetirementPlan,
    ];

    public function __construct(
        private LedgerEntryRepository $entries,
    ) {
    }

    /**
     * @return array{
     *     income: list<array{line: int, box: string|null, amount: BigInteger}>,
     *     netReceipts: BigInteger,
     *     totalIncome: BigInteger,
     *     expenses: list<array{line: int, box: string|null, amount: BigInteger}>,
     *     subtotals: array<string, BigInteger>,
     *     parts: array<string, BigInteger>,
     *     totalExpenses: BigInteger,
     *     result: BigInteger,
     *     outside: array<string, BigInteger>,
     *     unfiled: array<string, array{count: int, amount: BigInteger}>,
     *     foreign: list<string>,
     * }
     */
    public function forYear(Company $company, int $year, string $currency): array
    {
        $lines = $byHeading = $unfiled = $foreign = [];
        $rows = $this->entries->sumByHeading($company, new DateTimeImmutable($year . '-01-01'), new DateTimeImmutable($year . '-12-31'));

        foreach ($rows as $row) {
            if ($row['currency'] !== $currency) {
                $foreign[$row['currency']] = $row['currency'];

                continue;
            }

            $amount = BigInteger::of($row['total']);
            $heading = $row['heading'];

            if (! $heading instanceof TaxHeading) {
                // The expense book of a regime left behind is spending as well.
                $book = $row['book'] === LedgerBook::Revenue ? LedgerBook::Revenue->value : LedgerBook::Purchase->value;
                $unfiled[$book] = [
                    'count' => ($unfiled[$book]['count'] ?? 0) + $row['entries'],
                    'amount' => ($unfiled[$book]['amount'] ?? BigInteger::zero())->plus($amount),
                ];

                continue;
            }

            $byHeading[$heading->value] = ($byHeading[$heading->value] ?? BigInteger::zero())->plus($amount);

            if (null !== $line = $heading->line()) {
                $lines[$line] = ($lines[$line] ?? BigInteger::zero())->plus($amount);
            }
        }

        $of = static fn (int $line): BigInteger => $lines[$line] ?? BigInteger::zero();
        $row = static fn (int $line): array => ['line' => $line, 'box' => self::BOXES[$line] ?? null, 'amount' => $of($line)];
        $expenseLines = [8, 9, 10, ...range(12, 32)];
        $netReceipts = $of(1)->minus($of(3));
        $totalIncome = $netReceipts->plus($of(5))->plus($of(6));
        $totalExpenses = BigInteger::sum(...array_map($of, $expenseLines));

        return [
            'income' => array_map($row, [1, 3, 5, 6]),
            'netReceipts' => $netReceipts,
            'totalIncome' => $totalIncome,
            'expenses' => array_map($row, $expenseLines),
            'subtotals' => array_map(static fn (array $span): BigInteger => BigInteger::sum(...array_map($of, range(...$span))), self::SUBTOTALS),
            'parts' => array_map(static fn (TaxHeading $heading): BigInteger => $byHeading[$heading->value] ?? BigInteger::zero(), self::PARTS),
            'totalExpenses' => $totalExpenses,
            'result' => $totalIncome->minus($totalExpenses),
            'outside' => array_filter([
                TaxHeading::FixedAsset->value => $byHeading[TaxHeading::FixedAsset->value] ?? null,
                TaxHeading::Personal->value => $byHeading[TaxHeading::Personal->value] ?? null,
                TaxHeading::Contribution->value => $byHeading[TaxHeading::Contribution->value] ?? null,
            ]),
            'unfiled' => $unfiled,
            'foreign' => array_values($foreign),
        ];
    }
}
