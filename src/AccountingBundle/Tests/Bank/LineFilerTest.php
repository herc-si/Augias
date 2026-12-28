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

namespace Augias\AccountingBundle\Tests\Bank;

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Bank\LineFiler;
use Augias\AccountingBundle\Bank\LineFiling;
use Augias\AccountingBundle\Bank\Reconciler;
use Augias\AccountingBundle\Bank\ReconciliationRefused;
use Augias\AccountingBundle\Bank\ReconciliationSuggester;
use Augias\AccountingBundle\Bank\Suggestion;
use Augias\AccountingBundle\Entity\BankAccount;
use Augias\AccountingBundle\Entity\BankTransaction;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\BankTransactionStatus;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\LedgerEntrySource;
use Augias\AccountingBundle\Enum\SettlementMethod;
use Augias\AccountingBundle\Enum\TaxHeading;
use Augias\AccountingBundle\Listener\Doctrine\BankLineReopenListener;
use Augias\AccountingBundle\Report\SalesAndPurchases;
use Augias\AccountingBundle\Service\IncomeAndExpensesSetup;
use Augias\AccountingBundle\Service\LedgerLockDate;
use Augias\AccountingBundle\Tests\Dashboard\AccountingWidgetTestCase;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use function hash;

/**
 * A nurse's statement written in the books, line by line.
 */
#[CoversClass(LineFiler::class)]
#[CoversClass(Reconciler::class)]
#[CoversClass(ReconciliationSuggester::class)]
#[CoversClass(BankLineReopenListener::class)]
final class LineFilerTest extends AccountingWidgetTestCase
{
    private ?BankAccount $account = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::getContainer()->get(IncomeAndExpensesSetup::class)->apply();
    }

    public function testAnExpenseIsWrittenUnderItsHeading(): void
    {
        $line = $this->line(-4_550, 'PRLV SEPA MACSF 0926');
        $this->filer()->file($line, TaxHeading::Insurance, 'MACSF');

        $entry = $line->getLedgerEntry();
        self::assertInstanceOf(LedgerEntry::class, $entry);
        self::assertSame(LedgerBook::Purchase, $entry->getBook());
        self::assertSame(LedgerEntrySource::BankLine, $entry->getSource());
        self::assertSame(4_550, $entry->getAmount()->toInt());
        self::assertSame('2026-09-24', $entry->getEntryDate()->format('Y-m-d'));
        self::assertSame(SettlementMethod::DirectDebit, $entry->getSettlementMethod());
        self::assertNotNull($entry->getPeriod());
        self::assertSame(BankTransactionStatus::Matched, $line->getStatus());
    }

    public function testTheNextLineOfTheSamePartyIsOfferedTheSame(): void
    {
        $this->filer()->file($this->line(-4_550, 'PRLV SEPA MACSF 0926'), TaxHeading::Insurance, 'MACSF');
        $this->filer()->file($this->line(120_000, 'VIR CPAM DU RHONE 240926'), TaxHeading::Receipts, 'CPAM du Rhône');

        $filing = $this->filing($this->line(-4_550, 'PRLV SEPA MACSF 1026'));
        self::assertSame(TaxHeading::Insurance, $filing->heading);
        self::assertSame('MACSF', $filing->counterparty);

        self::assertSame('CPAM du Rhône', $this->filing($this->line(98_000, 'VIR CPAM DU RHONE 241026'))->counterparty);
    }

    /**
     * A patient's transfer carries their name: neither offered nor written.
     */
    public function testAPayersNameIsNotCopiedFromTheStatement(): void
    {
        $line = $this->line(3_500, 'VIR MME DURAND');
        $line->setCounterpartyName('MME DURAND');

        self::assertSame('', $this->filing($line)->counterparty);
        self::assertSame(TaxHeading::Receipts, $this->filing($line)->heading);

        $this->filer()->file($line, TaxHeading::Receipts, 'Dossier 1042');

        $entry = $line->getLedgerEntry();
        self::assertInstanceOf(LedgerEntry::class, $entry);
        self::assertStringNotContainsStringIgnoringCase('durand', $entry->getLabel() . $entry->getCounterpartyName() . $entry->getDocumentReference() . $entry->getNotes());
    }

    public function testWhatIsMissingIsAskedFor(): void
    {
        $line = $this->line(-1_000, 'CARTE STATION');

        self::assertSame('heading_required', $this->refusal(fn () => $this->filer()->file($line, null, 'Station')));
        self::assertSame('heading_required', $this->refusal(fn () => $this->filer()->file($line, TaxHeading::Receipts, 'Station')), 'Not a heading of the expenses.');
        self::assertSame('counterparty_required', $this->refusal(fn () => $this->filer()->file($line, TaxHeading::Vehicle, ' ')));

        $this->filer()->file($line, TaxHeading::Vehicle, 'Station');
        self::assertSame('line_settled', $this->refusal(fn () => $this->filer()->file($line, TaxHeading::Vehicle, 'Station')));
        self::assertCount(1, $this->entries());
    }

    public function testUndoingTakesTheEntryBackOut(): void
    {
        $line = $this->line(-1_000, 'CARTE STATION');
        $this->filer()->file($line, TaxHeading::Vehicle, 'Station');
        $this->reconciler()->reopen($line);

        self::assertSame([], $this->entries());
        self::assertSame(BankTransactionStatus::Unmatched, $line->getStatus());

        $this->filer()->file($line, TaxHeading::Travel, 'Station');
        self::assertCount(1, $this->entries());
    }

    public function testBooksShutOnTheLineAreLeftAsTheyAre(): void
    {
        $line = $this->line(-1_000, 'CARTE STATION');
        $this->filer()->file($line, TaxHeading::Vehicle, 'Station');
        $other = $this->line(-2_000, 'CARTE GARAGE');

        $this->config->set(AccountingSettings::LOCK_DATE, '2026-09-30');
        self::getContainer()->get(LedgerLockDate::class)->reset();

        self::assertSame('books_locked', $this->refusal(fn () => $this->reconciler()->reopen($line)));
        self::assertSame('books_locked', $this->refusal(fn () => $this->filer()->file($other, TaxHeading::Vehicle, 'Garage')));
        self::assertCount(1, $this->entries());
    }

    /**
     * Typed in before the statement came: tied to the line, not written twice.
     */
    public function testAnEntryTypedByHandIsOfferedAndKept(): void
    {
        $entry = new LedgerEntry()
            ->setBook(LedgerBook::Purchase)
            ->setEntryDate(new DateTimeImmutable('2026-09-22'))
            ->setLabel('Essence')
            ->setCounterpartyName('Station')
            ->setAmount(BigInteger::of(1_000))
            ->setCurrencyCode('EUR')
            ->setHeading(TaxHeading::Vehicle);
        $entry->setCompany($this->companyReference());
        $this->entityManager->persist($entry);
        $this->entityManager->flush();

        $line = $this->line(-1_000, 'CARTE STATION');
        $suggestions = self::getContainer()->get(ReconciliationSuggester::class)->suggest($line);
        self::assertSame([Suggestion::ENTRY], [$suggestions[0]->kind]);

        $this->reconciler()->match($line, Suggestion::ENTRY, $suggestions[0]->id);
        self::assertSame($entry, $line->getLedgerEntry());

        $this->reconciler()->reopen($line);
        self::assertCount(1, $this->entries(), 'It was not written from the line.');

        // Deleted in the books, it accounts for the line no longer.
        $this->reconciler()->match($line, Suggestion::ENTRY, $suggestions[0]->id);
        $this->entityManager->remove($entry);
        $this->entityManager->flush();
        self::assertSame(BankTransactionStatus::Unmatched, $line->getStatus());
        self::assertNull($line->getLedgerEntry());
    }

    public function testFiledLinesCountInSalesAndPurchases(): void
    {
        $this->filer()->file($this->line(120_000, 'VIR CPAM DU RHONE'), TaxHeading::Receipts, 'CPAM du Rhône');
        $this->filer()->file($this->line(-4_550, 'PRLV SEPA MACSF'), TaxHeading::Insurance, 'MACSF');

        $report = self::getContainer()->get(SalesAndPurchases::class)->forYear(2026, today: new DateTimeImmutable('2026-12-31'));
        self::assertSame('120000', (string) $report['EUR']['sales']);
        self::assertSame('4550', (string) $report['EUR']['purchases']);
    }

    public function testOnlyALiberalProfessionFilesLines(): void
    {
        $this->configureMicroEntreprise();
        $line = $this->line(-1_000, 'CARTE STATION');

        self::assertSame([], $this->filer()->filings([$line]));
    }

    private function filing(BankTransaction $line): LineFiling
    {
        return $this->filer()->filings([$line])[(string) $line->getId()];
    }

    private function line(int $cents, string $label): BankTransaction
    {
        if (! $this->account instanceof BankAccount) {
            $this->account = new BankAccount()->setName('Compte pro')->setCurrencyCode('EUR');
            $this->account->setCompany($this->companyReference());
            $this->entityManager->persist($this->account);
        }

        $line = new BankTransaction($this->account, new DateTimeImmutable('2026-09-24'), BigInteger::of($cents), $label, hash('sha256', $label . $cents));
        $this->entityManager->persist($line);
        $this->entityManager->flush();

        return $line;
    }

    /**
     * @return list<LedgerEntry>
     */
    private function entries(): array
    {
        return $this->entityManager->getRepository(LedgerEntry::class)->findBy(['company' => $this->companyReference()]);
    }

    /**
     * @param callable(): void $act
     */
    private function refusal(callable $act): string
    {
        try {
            $act();
        } catch (ReconciliationRefused $refused) {
            return $refused->getMessage();
        }

        return '';
    }

    private function filer(): LineFiler
    {
        return self::getContainer()->get(LineFiler::class);
    }

    private function reconciler(): Reconciler
    {
        return self::getContainer()->get(Reconciler::class);
    }
}
