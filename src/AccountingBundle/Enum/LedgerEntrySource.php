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
 * Where a ledger entry came from. Together with the source record's id this
 * forms the uniqueness key that keeps the automatic feeders idempotent — the
 * same captured payment can be flushed any number of times without ever
 * producing a second entry.
 *
 * {@see self::Manual} entries have no source id: nothing in the application
 * produced them, so nothing can deduplicate them either.
 */
enum LedgerEntrySource: string
{
    case InvoicePayment = 'invoice_payment';

    /**
     * Money given back to a client — a refunded credit note, or a payment
     * the gateway reversed. Its source id is whichever of those two
     * records it, so each stays idempotent on its own.
     */
    case InvoiceRefund = 'invoice_refund';

    /**
     * The goods sold on an invoice, out of a payment: a second revenue entry
     * beside {@see self::InvoicePayment}, under the sale of goods, for a
     * company whose main activity is services. An IT consultant who resells
     * hardware declares those sales apart (13/12/2026). Same source id as
     * the payment's own entry, which the unique key allows under another
     * source.
     */
    case PaymentGoods = 'payment_goods';

    /** That part given back: the goods' share of a refund. */
    case RefundGoods = 'refund_goods';

    case BillPayment = 'bill_payment';

    /** An invoice issued with goods on it, in the sales journal. */
    case InvoiceIssued = 'invoice_issued';

    /** A credit note taking goods back, in the sales journal. */
    case CreditNoteIssued = 'credit_note_issued';

    /**
     * A deposit on goods, in the sales journal: its tax fell due when it was
     * received, so it comes off what the invoice files for the delivery.
     */
    case DepositReceived = 'deposit_received';

    /** That deposit given back: its goods fall due on delivery again. */
    case DepositRefunded = 'deposit_refunded';

    /** A supplier's bill whose VAT is deductible on its date, in the purchase journal. */
    case BillReceived = 'bill_received';

    /** That deduction taken back, when the bill is cancelled. */
    case BillCancelled = 'bill_cancelled';

    /**
     * A supplier's credit note paid back: money in, the purchase register's
     * mirror of a payment. Its source id is the allocation that records it.
     */
    case BillRefund = 'bill_refund';

    /** A bank line filed under a heading, with no document behind it: its source id is the line. */
    case BankLine = 'bank_line';

    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::InvoicePayment => 'Invoice payment',
            self::InvoiceRefund => 'Refund to client',
            self::PaymentGoods => 'Invoice payment, goods',
            self::RefundGoods => 'Refund to client, goods',
            self::BillPayment => 'Supplier payment',
            self::InvoiceIssued => 'Invoice issued',
            self::CreditNoteIssued => 'Credit note issued',
            self::DepositReceived => 'Deposit received',
            self::DepositRefunded => 'Deposit refunded',
            self::BillReceived => 'Supplier bill received',
            self::BillCancelled => 'Supplier bill cancelled',
            self::BillRefund => 'Supplier refund',
            self::BankLine => 'Bank statement',
            self::Manual => 'Manual entry',
        };
    }

    public function translationKey(): string
    {
        return match ($this) {
            self::InvoicePayment => 'accounting.entry.source.invoice_payment',
            self::InvoiceRefund => 'accounting.entry.source.invoice_refund',
            self::PaymentGoods => 'accounting.entry.source.payment_goods',
            self::RefundGoods => 'accounting.entry.source.refund_goods',
            self::BillPayment => 'accounting.entry.source.bill_payment',
            self::InvoiceIssued => 'accounting.entry.source.invoice_issued',
            self::CreditNoteIssued => 'accounting.entry.source.credit_note_issued',
            self::DepositReceived => 'accounting.entry.source.deposit_received',
            self::DepositRefunded => 'accounting.entry.source.deposit_refunded',
            self::BillReceived => 'accounting.entry.source.bill_received',
            self::BillCancelled => 'accounting.entry.source.bill_cancelled',
            self::BillRefund => 'accounting.entry.source.bill_refund',
            self::BankLine => 'accounting.entry.source.bank_line',
            self::Manual => 'accounting.entry.source.manual',
        };
    }

    /**
     * Whether entries from this source are maintained by the application. Only
     * manual entries may have their amount and date edited freely; the rest
     * mirror a payment record and would silently drift out of sync with it.
     */
    public function isAutomatic(): bool
    {
        return $this !== self::Manual;
    }
}
