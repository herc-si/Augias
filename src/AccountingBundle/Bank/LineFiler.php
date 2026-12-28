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

use Augias\AccountingBundle\Entity\BankTransaction;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\BankTransactionStatus;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\AccountingBundle\Enum\SettlementMethod;
use Augias\AccountingBundle\Enum\TaxHeading;
use Augias\AccountingBundle\Model\AccountingProfile;
use Augias\AccountingBundle\Repository\BankTransactionRepository;
use Augias\AccountingBundle\Repository\LedgerEntryRepository;
use Augias\AccountingBundle\Service\AccountingPeriodManager;
use Augias\AccountingBundle\Service\AccountingProfileProvider;
use Augias\AccountingBundle\Service\CompanyBooks;
use Augias\AccountingBundle\Service\LedgerLockDate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\UnicodeString;
use Symfony\Contracts\Translation\TranslatorInterface;
use function in_array;
use function mb_substr;
use function preg_match;
use function trim;

/**
 * Writes a bank line straight into the books of a liberal profession, under a
 * heading of the form 2035: most of its money moves with no invoice behind it.
 *
 * The next line of the same party is offered under the same heading, so that
 * a monthly transfer or direct debit takes one click.
 *
 * Money in may come from a patient, whose name must never enter the books:
 * the bank's wording is not copied, and the payer is asked for until a line
 * of the same party has been filed.
 *
 * Only without VAT: one that charges it has a rate to give, on the entry form.
 *
 * @see \Augias\AccountingBundle\Tests\Bank\LineFilerTest
 */
final readonly class LineFiler
{
    public function __construct(
        private AccountingProfileProvider $profileProvider,
        private CompanyBooks $books,
        private BankTransactionRepository $transactions,
        private LedgerEntryRepository $entries,
        private AccountingPeriodManager $periodManager,
        private LedgerLockDate $lockDate,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<BankTransaction> $lines
     *
     * @return array<string, LineFiling> by line id; none where lines are not filed
     */
    public function filings(array $lines): array
    {
        $filings = $filed = [];

        foreach ($lines as $line) {
            $profile = $this->profileProvider->forCompany($line->getCompany());
            $headings = $this->headings($profile, $line);

            if (BankTransactionStatus::Unmatched !== $line->getStatus() || [] === $headings) {
                continue;
            }

            $filed = [] === $filed ? $this->lastFiled($line) : $filed;
            $last = $filed[$this->party($line)] ?? null;
            $bankName = $line->isCredit() ? '' : $this->bankName($line);

            $filings[(string) $line->getId()] = new LineFiling(
                $headings,
                $last?->getHeading() ?? ($line->isCredit()
                    ? TaxHeading::Receipts
                    : $this->entries->lastHeadingFor($line->getCompany(), $this->book($line), $bankName)),
                $last?->getCounterpartyName() ?? $bankName,
            );
        }

        return $filings;
    }

    /**
     * @throws ReconciliationRefused
     */
    public function file(BankTransaction $line, ?TaxHeading $heading, string $counterparty): void
    {
        if (BankTransactionStatus::Unmatched !== $line->getStatus()) {
            throw new ReconciliationRefused('line_settled');
        }

        $profile = $this->profileProvider->forCompany($line->getCompany());

        if (! $heading instanceof TaxHeading || ! in_array($heading, $this->headings($profile, $line), true)) {
            throw new ReconciliationRefused('heading_required');
        }

        $counterparty = trim($counterparty);

        if ('' === $counterparty) {
            throw new ReconciliationRefused('counterparty_required');
        }

        $book = $this->book($line);
        $entry = new LedgerEntry()
            ->setBook($book)
            ->setSource(LedgerEntrySource::BankLine)
            ->setSourceId($line->getId())
            ->setEntryDate($line->getBookingDate())
            ->setLabel($line->isCredit() ? $this->translator->trans($heading->translationKey()) : $line->getLabel())
            ->setCounterpartyName(mb_substr($counterparty, 0, 255))
            ->setAmount($line->getAmount()->abs())
            ->setCurrencyCode($line->getBankAccount()->getCurrencyCode())
            ->setSettlementMethod($this->settlementMethod($line))
            ->setHeading($heading);

        if (LedgerBook::Revenue === $book) {
            $entry->setActivityNature($profile->primaryActivity);
        }

        if ('' === trim($entry->getLabel())) {
            $entry->setLabel($this->translator->trans($heading->translationKey()));
        }

        $entry->setCompany($line->getCompany());
        $this->periodManager->assignPeriod($entry, $profile->declarationPeriodicity, $profile->fiscalYearStartMonth);

        if ($this->lockDate->shuts($entry)) {
            throw new ReconciliationRefused('books_locked');
        }

        $this->entityManager->persist($entry);
        $line->matchLedgerEntry($entry);
        $this->entityManager->flush();
    }

    /**
     * @return list<TaxHeading>
     */
    private function headings(AccountingProfile $profile, BankTransaction $line): array
    {
        if (! $profile->vatExempt || $line->getAmount()->isZero() || $line->getBankAccount()->getCurrencyCode() !== $profile->currencyCode) {
            return [];
        }

        return $this->books->headings($profile, $this->book($line));
    }

    private function book(BankTransaction $line): LedgerBook
    {
        return $line->isCredit() ? LedgerBook::Revenue : LedgerBook::Purchase;
    }

    /**
     * @return array<string, LedgerEntry> the last entry written from a line of each party
     */
    private function lastFiled(BankTransaction $of): array
    {
        $filed = [];

        foreach ($this->transactions->findFiled($of->getCompany()) as $line) {
            $entry = $line->getLedgerEntry();

            if ($entry instanceof LedgerEntry && $entry->getHeading() instanceof TaxHeading) {
                $filed[$this->party($line)] ??= $entry;
            }
        }

        return $filed;
    }

    /**
     * What two lines of the same party have in common. A label carries dates
     * and numbers that change every month: they are left out.
     */
    private function party(BankTransaction $line): string
    {
        $name = trim((string) $line->getCounterpartyName());

        return ($line->isCredit() ? '+' : '-') . new UnicodeString('' === $name ? $line->getLabel() : $name)->ascii()->lower()->replaceMatches('/[^a-z]+/', '');
    }

    private function bankName(BankTransaction $line): string
    {
        $name = trim((string) $line->getCounterpartyName());

        return '' === $name ? trim($line->getLabel()) : $name;
    }

    private function settlementMethod(BankTransaction $line): SettlementMethod
    {
        $label = (string) new UnicodeString($line->getLabel())->ascii()->lower();

        return match (true) {
            1 === preg_match('/\b(prlv|prelevement|prelevt)\b/', $label) => SettlementMethod::DirectDebit,
            1 === preg_match('/\b(cheques?|chq)\b/', $label) => SettlementMethod::Check,
            1 === preg_match('/\b(carte|cb)\b/', $label) => SettlementMethod::CreditCard,
            default => SettlementMethod::BankTransfer,
        };
    }
}
