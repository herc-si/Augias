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

namespace Augias\AccountingBundle\Bank\Parser;

use Augias\AccountingBundle\Bank\ParsedTransaction;
use Augias\AccountingBundle\Bank\UnreadableStatement;
use Brick\Math\BigDecimal;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\String\UnicodeString;
use function array_map;
use function array_slice;
use function fgetcsv;
use function fopen;
use function fwrite;
use function in_array;
use function preg_match;
use function rewind;
use function str_contains;
use function trim;

/**
 * CSV — the format every bank offers and no two write alike.
 *
 * The separator is the one that makes a heading appear, the columns are found
 * by their headings (French or English, accents, case and a closing "(EUR)"
 * aside), and the amount is read
 * either from one signed column or from a debit and a credit column. The
 * lines above the heading, where some banks put the account's name and
 * balance, are skipped.
 *
 * @see \Augias\AccountingBundle\Tests\Bank\ParserTest
 */
#[AsTaggedItem(priority: 10)]
final class CsvParser implements StatementParser
{
    private const array DATE = ['date operation', 'dateop', 'date de l operation', 'date', 'date comptable', 'date de comptabilisation', 'booking date', 'transaction date', 'completed date', 'date valeur', 'date de valeur', 'value date'];

    private const array LABEL = ['libelle', 'libelle operation', 'libelle de l operation', 'description', 'label', 'intitule', 'detail', 'details', 'nature de l operation', 'motif'];

    private const array AMOUNT = ['montant', 'montant operation', 'montant de l operation', 'amount', 'valeur'];

    private const array DEBIT = ['debit', 'montant debit', 'sortie'];

    private const array CREDIT = ['credit', 'montant credit', 'entree'];

    public function name(): string
    {
        return 'CSV';
    }

    public function supports(string $content): bool
    {
        // Anything that is text, short of what plainly is another format: "no
        // such columns in the CSV" helps nobody who sent a PDF or a picture.
        return ! str_contains($content, "\0") && 1 !== preg_match('/^\s*(?:<|%PDF)/', $content);
    }

    public function parse(string $content): array
    {
        [$columns, $rows] = $this->table($content);
        $transactions = [];

        foreach ($rows as $row) {
            $date = trim($row[$columns['date']] ?? '');

            // A total at the foot, a blank line: not an operation.
            if ('' === $date) {
                continue;
            }

            $transactions[] = new ParsedTransaction(
                date: StatementText::date($date),
                amount: $this->amount($row, $columns),
                label: trim($row[$columns['label']] ?? ''),
            );
        }

        return $transactions;
    }

    /**
     * The columns, and the rows under their heading. The bank's preamble may
     * hold none of the separator, or another one: only the heading tells.
     *
     * @return array{array{date: int, label: int, amount?: int, debit?: int, credit?: int}, list<list<string>>}
     */
    private function table(string $content): array
    {
        foreach ([';', ',', "\t", '|'] as $separator) {
            $rows = $this->rows($content, $separator);

            foreach ($rows as $index => $row) {
                $columns = $this->columns($row);

                if (null !== $columns) {
                    return [$columns, array_slice($rows, $index + 1)];
                }
            }
        }

        throw new UnreadableStatement('csv_columns');
    }

    /**
     * @return list<list<string>>
     */
    private function rows(string $content, string $separator): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $rows = [];

        while (false !== ($row = fgetcsv($stream, null, $separator, '"', ''))) {
            if ([null] !== $row) {
                $rows[] = array_map(static fn (?string $cell): string => (string) $cell, $row);
            }
        }

        return $rows;
    }

    /**
     * @param list<string> $row
     *
     * @return array{date: int, label: int, amount?: int, debit?: int, credit?: int}|null the row's columns, when it is the heading
     */
    private function columns(array $row): ?array
    {
        $found = [];

        foreach ($row as $index => $heading) {
            $key = (string) new UnicodeString($heading)->ascii()->lower()->replaceMatches('/[^a-z]+/', ' ')->trim()->replaceMatches('/( en)? (eur|euros?)$/', '');

            foreach (['date' => self::DATE, 'label' => self::LABEL, 'amount' => self::AMOUNT, 'debit' => self::DEBIT, 'credit' => self::CREDIT] as $role => $names) {
                if (! isset($found[$role]) && in_array($key, $names, true)) {
                    $found[$role] = $index;
                }
            }
        }

        if (! isset($found['date'], $found['label']) || (! isset($found['amount']) && ! isset($found['debit'], $found['credit']))) {
            return null;
        }

        return $found;
    }

    /**
     * @param list<string> $row
     * @param array{date: int, label: int, amount?: int, debit?: int, credit?: int} $columns
     */
    private function amount(array $row, array $columns): BigDecimal
    {
        if (isset($columns['amount']) && '' !== trim($row[$columns['amount']] ?? '')) {
            return StatementText::amount($row[$columns['amount']]);
        }

        $debit = trim($row[$columns['debit'] ?? -1] ?? '');
        $credit = trim($row[$columns['credit'] ?? -1] ?? '');

        if ('' === $credit && '' === $debit) {
            throw new UnreadableStatement('invalid_amount', ['%value%' => '']);
        }

        // The column that does not apply is left empty by most banks, filled
        // with "0,00" by some. A debit is written positive or negative: out is out.
        $in = '' === $credit ? BigDecimal::zero() : StatementText::amount($credit)->abs();

        return $in->isZero() && '' !== $debit ? StatementText::amount($debit)->abs()->negated() : $in;
    }
}
