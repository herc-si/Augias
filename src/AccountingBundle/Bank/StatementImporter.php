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

namespace Augias\AccountingBundle\Bank;

use Augias\AccountingBundle\Bank\Parser\StatementParser;
use Augias\AccountingBundle\Bank\Parser\StatementText;
use Augias\AccountingBundle\Entity\BankAccount;
use Augias\AccountingBundle\Entity\BankTransaction;
use Augias\AccountingBundle\Repository\BankTransactionRepository;
use Augias\CoreBundle\Company\BankDetails;
use Augias\MoneyBundle\Currency\CurrencyScale;
use Brick\Math\RoundingMode;
use Doctrine\ORM\EntityManagerInterface;
use Money\Currency;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use function array_keys;
use function array_values;
use function count;
use function hash;
use function strtoupper;
use function trim;

/**
 * Reads a statement file into an account's lines.
 *
 * Importing the same statement twice, or two that overlap, adds nothing
 * twice: each line carries a fingerprint — its date, amount and label, with
 * the bank's reference when the format has one, numbered when a file holds
 * identical lines (two coffees on the same day are two lines). The reference
 * is not enough by itself: some banks number each statement from 1, or write
 * "NOTPROVIDED" everywhere, and lines would be taken for others and lost.
 *
 * A file that names its account only gives that account its lines: put under
 * another, they would be matched against payments they do not prove.
 *
 * @see \Augias\AccountingBundle\Tests\Bank\ReconciliationTest
 */
final readonly class StatementImporter
{
    /**
     * @param iterable<StatementParser> $parsers most specific first
     */
    public function __construct(
        #[AutowireIterator(StatementParser::TAG)]
        private iterable $parsers,
        private BankTransactionRepository $transactions,
        private EntityManagerInterface $entityManager,
        private CurrencyScale $scale = new CurrencyScale(),
    ) {
    }

    /**
     * @throws UnreadableStatement
     */
    public function import(BankAccount $account, string $content): ImportResult
    {
        $content = StatementText::utf8($content);

        if ('' === trim($content)) {
            throw new UnreadableStatement('empty');
        }

        $parser = $this->parserFor($content);
        $currency = new Currency($account->getCurrencyCode());
        $lines = [];
        $occurrences = [];
        // Fingerprints of lines imported when the reference alone made one.
        $formerly = [];

        foreach ($this->ofAccount($account, $parser->parse($content)) as $parsed) {
            if (null !== $parsed->currency && strtoupper($parsed->currency) !== $account->getCurrencyCode()) {
                throw new UnreadableStatement('currency', ['%statement%' => strtoupper($parsed->currency), '%account%' => $account->getCurrencyCode()]);
            }

            $amount = $this->scale->toMinorUnit($parsed->amount, $currency)->toScale(0, RoundingMode::HalfEven)->toBigInteger();

            $key = $parsed->date->format('Y-m-d') . '|' . $amount . '|' . $parsed->label;

            if (null !== $parsed->reference) {
                $key = 'ref|' . $parsed->reference . '|' . $key;
            }

            $occurrences[$key] = ($occurrences[$key] ?? 0) + 1;
            $fingerprint = hash('sha256', $key . '|' . $occurrences[$key]);

            if (null !== $parsed->reference && 1 === $occurrences[$key]) {
                $formerly[$fingerprint] = hash('sha256', 'ref|' . $parsed->reference);
            }

            $lines[$fingerprint] = new BankTransaction($account, $parsed->date, $amount, $parsed->label, $fingerprint)
                ->setCounterpartyName($parsed->counterparty)
                ->setReference($parsed->reference);
        }

        $known = $this->transactions->knownFingerprints($account, [...array_keys($lines), ...array_values($formerly)]);
        $imported = 0;

        foreach ($lines as $fingerprint => $line) {
            $former = $known[$formerly[$fingerprint] ?? ''] ?? null;

            if (isset($known[$fingerprint]) || $former === $line->getBookingDate()->format('Y-m-d') . '|' . $line->getAmount()) {
                continue;
            }

            $this->entityManager->persist($line);
            ++$imported;
        }

        $this->entityManager->flush();

        return new ImportResult($parser->name(), $imported, count($lines) - $imported);
    }

    /**
     * The lines about this account. Some banks put several accounts in one
     * file: the others' are left out. Unless both the file and the account
     * have an IBAN, there is nothing to tell them by.
     *
     * @param list<ParsedTransaction> $transactions
     *
     * @return list<ParsedTransaction>
     */
    private function ofAccount(BankAccount $account, array $transactions): array
    {
        $iban = BankDetails::compact($account->getIban());

        if ('' === $iban) {
            return $transactions;
        }

        $others = [];
        $own = [];

        foreach ($transactions as $transaction) {
            $named = BankDetails::compact($transaction->accountIban);

            if ('' === $named || $named === $iban) {
                $own[] = $transaction;
            } else {
                $others[] = $named;
            }
        }

        if ([] === $own && [] !== $others) {
            throw new UnreadableStatement('other_account', ['%statement%' => $others[0], '%account%' => $iban]);
        }

        return $own;
    }

    private function parserFor(string $content): StatementParser
    {
        foreach ($this->parsers as $parser) {
            if ($parser->supports($content)) {
                return $parser;
            }
        }

        throw new UnreadableStatement('format');
    }
}
