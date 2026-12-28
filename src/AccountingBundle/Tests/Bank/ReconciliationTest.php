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
use Augias\AccountingBundle\Bank\Reconciler;
use Augias\AccountingBundle\Bank\ReconciliationRefused;
use Augias\AccountingBundle\Bank\ReconciliationSuggester;
use Augias\AccountingBundle\Bank\StatementImporter;
use Augias\AccountingBundle\Bank\Suggestion;
use Augias\AccountingBundle\Bank\UnreadableStatement;
use Augias\AccountingBundle\Entity\BankAccount;
use Augias\AccountingBundle\Entity\BankTransaction;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\BankTransactionStatus;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Tests\Dashboard\AccountingWidgetTestCase;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use function array_filter;
use function explode;
use function file_get_contents;
use function hash;
use function str_replace;

/**
 * From a statement file to the books: import, what each line most likely
 * is, and the payment a match records.
 */
#[CoversClass(StatementImporter::class)]
#[CoversClass(ReconciliationSuggester::class)]
#[CoversClass(Reconciler::class)]
final class ReconciliationTest extends AccountingWidgetTestCase
{
    public function testImportingTheSameStatementTwiceAddsNothingTwice(): void
    {
        $account = $this->account();
        $csv = "Date;Libellé;Montant\n24/09/2026;Café;-3,50\n24/09/2026;Café;-3,50\n25/09/2026;VIR ACME;120,00\n";

        $first = $this->importer()->import($account, $csv);
        $again = $this->importer()->import($account, $csv);

        // Two coffees the same day are two lines, not one seen twice.
        self::assertSame(3, $first->imported);
        self::assertSame(0, $again->imported);
        self::assertSame(3, $again->duplicates);
        self::assertSame('CSV', $first->format);

        $line = $this->entityManager->getRepository(BankTransaction::class)->findOneBy(['label' => 'VIR ACME']);
        self::assertInstanceOf(BankTransaction::class, $line);
        self::assertTrue($line->getAmount()->isEqualTo(12000), 'Stored in cents.');
    }

    /**
     * A bank that numbers each statement from 1, or puts the same words in
     * every reference: no line may be taken for another.
     */
    public function testAReferenceUsedAgainLosesNoLine(): void
    {
        $account = $this->account();
        $september = $this->ofx(['20260924', '-10.00', 'A'], ['20260924', '-20.00', 'B'], ['20260924', '-20.00', 'B']);

        self::assertSame(3, $this->importer()->import($account, $september)->imported);
        self::assertSame(1, $this->importer()->import($account, $this->ofx(['20261024', '-10.00', 'A']))->imported);
        self::assertSame(0, $this->importer()->import($account, $september)->imported);
    }

    /**
     * Lines imported when the reference alone was the fingerprint are still
     * recognised.
     */
    public function testALineImportedByAnEarlierVersionIsKnown(): void
    {
        $account = $this->account();
        $this->entityManager->persist(new BankTransaction($account, new DateTimeImmutable('2026-09-24'), BigInteger::of(-1000), 'A', hash('sha256', 'ref|NOTPROVIDED')));
        $this->entityManager->flush();

        $result = $this->importer()->import($account, $this->ofx(['20260924', '-10.00', 'A'], ['20260925', '-10.00', 'A']));

        self::assertSame(1, $result->imported);
        self::assertSame(1, $result->duplicates);
    }

    public function testALineAlreadySettledIsNotMatchedAgain(): void
    {
        $first = $this->owedInvoice(5000, 'FACT-2026-0071', true);
        $second = $this->owedInvoice(5000, 'FACT-2026-0072', true);
        $line = $this->importLine('VIR ACME;50,00');
        $this->reconciler()->match($line, Suggestion::INVOICE, (string) $first->getId());

        try {
            $this->reconciler()->match($line, Suggestion::INVOICE, (string) $second->getId());
            self::fail('One transfer cannot pay two invoices.');
        } catch (ReconciliationRefused) {
        }

        self::assertSame(InvoiceStatus::Pending, $second->getStatus());
        self::assertCount(0, $second->getPayments());
    }

    public function testAStatementInAnotherCurrencyIsRefused(): void
    {
        $this->expectException(UnreadableStatement::class);

        // The fixture is in euros; the account in dollars.
        $this->importer()->import($this->account(currency: 'USD'), (string) file_get_contents(__DIR__ . '/Fixtures/camt053.xml'));
    }

    /**
     * Put under the wrong account, a statement's lines would be matched
     * against payments they do not prove.
     */
    public function testAStatementOfAnotherAccountIsRefused(): void
    {
        $camt = (string) file_get_contents(__DIR__ . '/Fixtures/camt053.xml');
        $account = $this->account()->setIban('FR14 2004 1010 0505 0001 3M02 606');

        try {
            $this->importer()->import($account, $camt);
            self::fail('The statement names another account.');
        } catch (UnreadableStatement $refused) {
            self::assertSame('other_account', $refused->getMessage());
        }

        self::assertSame(2, $this->importer()->import($account->setIban('fr76 3000 6000 0112 3456 7890 189'), $camt)->imported);
        self::assertSame(2, $this->importer()->import($this->account('Sans IBAN'), $camt)->imported, 'Nothing to compare with.');
    }

    /**
     * Some banks put every account in one file: only this one's lines.
     */
    public function testAFileOfSeveralAccountsGivesOnlyTheLinesOfThisOne(): void
    {
        $camt = (string) file_get_contents(__DIR__ . '/Fixtures/camt053.xml');
        $other = '<Stmt><Id>2</Id><Acct><Id><IBAN>FR1420041010050500013M02606</IBAN></Id></Acct><Ntry><Amt Ccy="EUR">7.00</Amt><CdtDbtInd>DBIT</CdtDbtInd><Sts>BOOK</Sts><BookgDt><Dt>2026-09-24</Dt></BookgDt></Ntry></Stmt></BkToCstmrStmt>';

        $result = $this->importer()->import($this->account()->setIban('FR1420041010050500013M02606'), str_replace('</BkToCstmrStmt>', $other, $camt));

        self::assertSame(1, $result->imported);
    }

    /**
     * What is no statement at all is not told off for its CSV columns.
     */
    #[DataProvider('otherFiles')]
    public function testAFileOfAnotherKindIsSaidToBeOne(string $content): void
    {
        $this->expectExceptionObject(new UnreadableStatement('format'));

        $this->importer()->import($this->account(), $content);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherFiles(): iterable
    {
        yield 'another XML' => ['<?xml version="1.0"?><Document><BkToCstmrDbtCdtNtfctn/></Document>'];
        yield 'a PDF' => ["%PDF-1.7\nstream"];
        yield 'a picture' => ["\x89PNG\r\n\x1a\n\0\0\0\rIHDR"];
    }

    /**
     * Money in matching an invoice still owed: matching records the payment,
     * the invoice is paid, and the books take the receipt on the bank's date.
     */
    public function testMatchingAnOwedInvoiceRecordsItsPayment(): void
    {
        $this->configureMicroEntreprise();
        $invoice = $this->owedInvoice(12000, 'FACT-2026-0042', isCompany: true);
        $line = $this->importLine('VIR ACME FACT-2026-0042;120,00');

        $suggestions = $this->suggester()->suggest($line);
        self::assertNotEmpty($suggestions);
        self::assertSame(Suggestion::INVOICE, $suggestions[0]->kind);
        self::assertSame((string) $invoice->getId(), $suggestions[0]->id);

        $this->reconciler()->match($line, Suggestion::INVOICE, $suggestions[0]->id);

        $this->entityManager->clear();
        $invoice = $this->entityManager->find(Invoice::class, $invoice->getId());
        $line = $this->entityManager->find(BankTransaction::class, $line->getId());
        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertInstanceOf(BankTransaction::class, $line);
        self::assertSame(InvoiceStatus::Paid, $invoice->getStatus());
        self::assertSame(BankTransactionStatus::Matched, $line->getStatus());
        self::assertInstanceOf(Payment::class, $line->getPayment());
        self::assertSame('2026-09-24', $line->getPayment()->getCompleted()?->format('Y-m-d'));

        $entry = $this->entityManager->getRepository(LedgerEntry::class)->findOneBy(['book' => LedgerBook::Revenue, 'sourceId' => $line->getPayment()->getId()]);
        self::assertInstanceOf(LedgerEntry::class, $entry, 'The receipt reaches the books through the payment.');
        self::assertSame('2026-09-24', $entry->getEntryDate()->format('Y-m-d'));

        // And the line proves nothing twice.
        self::assertSame([], $this->suggester()->suggest($this->importLine('VIR ACME FACT-2026-0042;120,00', '25/09/2026')));
    }

    /**
     * Stripe pays 2,70 € for the 3 € the client paid (Rémi, 28/12/2026).
     */
    public function testAPaymentIsRecognisedByWhatIsLeftOnceTheFeeIsTaken(): void
    {
        $this->configureMicroEntreprise();
        $payment = new Payment()->setStatus(PaymentStatus::Captured)->setCompleted(new DateTimeImmutable('2026-09-22'))->setFee(30);
        $payment->setTotalAmount(300);
        $payment->setCurrencyCode('EUR');
        $payment->setCompany($this->companyReference());
        $this->entityManager->persist($payment);
        $this->entityManager->flush();

        $line = $this->importLine('STRIPE;2,70');
        $suggestions = $this->suggester()->suggest($line);
        self::assertCount(1, $suggestions);
        self::assertSame(Suggestion::PAYMENT, $suggestions[0]->kind);

        $this->reconciler()->match($line, Suggestion::PAYMENT, $suggestions[0]->id);
        self::assertSame($payment, $line->getPayment());
    }

    public function testAPaymentAlreadyRecordedIsOnlyConfirmed(): void
    {
        $this->configureMicroEntreprise();
        $invoice = $this->owedInvoice(12000, 'FACT-2026-0043', isCompany: true);
        $this->reconciler()->match($this->importLine('VIR ACME;120,00', '20/09/2026'), Suggestion::INVOICE, (string) $invoice->getId());
        $payments = $this->entityManager->getRepository(Payment::class)->count([]);

        // The same money seen on a second account's statement, days later.
        $other = $this->account('Autre banque');
        $line = $this->importLine('ACME;120,00', '23/09/2026', $other);
        $line->reopen();
        $this->entityManager->flush();

        $suggestions = $this->suggester()->suggest($line);

        self::assertSame([], array_filter($suggestions, static fn (Suggestion $s): bool => Suggestion::PAYMENT === $s->kind), 'Already matched to the first line.');
        self::assertSame($payments, $this->entityManager->getRepository(Payment::class)->count([]));
    }

    public function testMoneyOutPaysASupplierBill(): void
    {
        $this->configureReelNormal();
        $bill = $this->owedBill(4990, 'HEB-7');
        $line = $this->importLine('PRLV HEBERGEUR HEB-7;-49,90');

        $suggestions = $this->suggester()->suggest($line);
        self::assertSame(Suggestion::BILL, $suggestions[0]->kind);

        $this->reconciler()->match($line, Suggestion::BILL, (string) $bill->getId());

        $this->entityManager->clear();
        $bill = $this->entityManager->find(Bill::class, $bill->getId());
        self::assertInstanceOf(Bill::class, $bill);
        self::assertSame(BillStatus::Paid, $bill->getStatus());
    }

    /**
     * A private customer's payment is kept only where the books are — the
     * rule of the cash register holds here as on the payment screen.
     */
    public function testAPrivateCustomersPaymentStillNeedsTheBooks(): void
    {
        $this->config->set(AccountingSettings::REGIME, '');
        $this->config->set(AccountingSettings::VAT_EXEMPT, '0');
        $invoice = $this->owedInvoice(12000, 'FACT-2026-0044', isCompany: false);
        $line = $this->importLine('VIR DUPONT;120,00');

        $this->expectException(ReconciliationRefused::class);
        $this->expectExceptionMessage('books_required');

        $this->reconciler()->match($line, Suggestion::INVOICE, (string) $invoice->getId());
    }

    public function testALineSetAsideCanBeTakenBack(): void
    {
        $line = $this->importLine('VIREMENT INTERNE;500,00');

        $this->reconciler()->ignore($line);
        self::assertSame(BankTransactionStatus::Ignored, $line->getStatus());

        $this->reconciler()->reopen($line);
        self::assertSame(BankTransactionStatus::Unmatched, $line->getStatus());
    }

    private function account(string $name = 'Compte courant', string $currency = 'EUR'): BankAccount
    {
        $account = new BankAccount()->setName($name)->setCurrencyCode($currency);

        $account->setCompany($this->companyReference());
        $this->entityManager->persist($account);
        $this->entityManager->flush();

        return $account;
    }

    /**
     * @param array{string, string, string} ...$lines date, amount and name
     */
    private function ofx(array ...$lines): string
    {
        $content = '<OFX><CURDEF>EUR<BANKTRANLIST>';

        foreach ($lines as [$date, $amount, $name]) {
            $content .= "<STMTTRN><DTPOSTED>{$date}<TRNAMT>{$amount}<FITID>NOTPROVIDED<NAME>{$name}</STMTTRN>";
        }

        return $content . '</BANKTRANLIST></OFX>';
    }

    private function importLine(string $row, string $date = '24/09/2026', ?BankAccount $account = null): BankTransaction
    {
        $account ??= $this->account();
        [$label] = explode(';', $row);
        $this->importer()->import($account, "Date;Libellé;Montant\n" . $date . ';' . $row . "\n");

        $line = $this->entityManager->getRepository(BankTransaction::class)->findOneBy(['bankAccount' => $account, 'label' => $label], ['created' => 'DESC']);
        self::assertInstanceOf(BankTransaction::class, $line);

        return $line;
    }

    private function owedInvoice(int $cents, string $number, bool $isCompany): Invoice
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'isCompany' => $isCompany, 'name' => ($isCompany ? 'Acme ' : 'Jean Dupont ') . $number]);
        $this->bankTransferMethod();

        $invoice = new Invoice();
        $invoice->setCompany($this->companyReference());
        $invoice->setClient($this->entityManager->find(Client::class, $client->getId()));
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setInvoiceId($number);
        $invoice->setInvoiceDate(new DateTimeImmutable('2026-09-01'));
        // The total, and so the balance, are worked out from the lines.
        $invoice->addLine(new Line()->setDescription('Consulting')->setPrice($cents)->setQty(1));

        $this->entityManager->persist($invoice);
        $this->entityManager->flush();

        return $invoice;
    }

    private function bankTransferMethod(): void
    {
        if (null !== $this->entityManager->getRepository(PaymentMethod::class)->findOneBy(['gatewayName' => 'bank_transfer'])) {
            return;
        }

        $method = new PaymentMethod();
        $method->setName('Virement');
        $method->setGatewayName('bank_transfer');
        $method->setFactoryName(PaymentMethod::FACTORY_OFFLINE);
        $method->setInternal(true);
        $method->setEnabled(true);
        $method->setCompany($this->companyReference());
        $this->entityManager->persist($method);
        $this->entityManager->flush();
    }

    private function owedBill(int $cents, string $number): Bill
    {
        $supplier = new Client();
        $supplier->setCompany($this->companyReference())->setName('Hébergeur ' . $number)->setIsClient(false)->setIsSupplier(true)->setCurrencyCode('EUR');
        $this->entityManager->persist($supplier);

        $bill = new Bill();
        $bill->setCompany($this->companyReference())
            ->setSupplier($supplier)
            ->setBillNumber($number)
            ->setIssueDate(new DateTimeImmutable('2026-09-01'))
            ->setDueDate(new DateTimeImmutable('2026-09-30'))
            ->setTotalAmount(BigInteger::of($cents))
            ->setCurrencyCode('EUR')
            ->setStatus(BillStatus::Pending);
        $this->entityManager->persist($bill);
        $this->entityManager->flush();

        return $bill;
    }

    private function importer(): StatementImporter
    {
        return self::getContainer()->get(StatementImporter::class);
    }

    private function suggester(): ReconciliationSuggester
    {
        return self::getContainer()->get(ReconciliationSuggester::class);
    }

    private function reconciler(): Reconciler
    {
        return self::getContainer()->get(Reconciler::class);
    }
}
