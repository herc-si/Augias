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

namespace Augias\ElectronicInvoicingBundle\Provider;

use DateTimeImmutable;
use RuntimeException;

/**
 * A provider that files e-reporting data — sales to private individuals and
 * the payments for them, sales to businesses abroad, and payments on invoices
 * sent through it — which it
 * passes on to the tax administration.
 */
interface ElectronicReporterInterface
{
    /**
     * @param array<string, mixed>       $config
     * @param list<ReportedTransaction> $transactions
     *
     * @return list<string> the platform's ids for what it stored
     *
     * @throws RuntimeException
     */
    public function reportTransactions(array $config, array $transactions): array;

    /**
     * @param array<string, mixed>   $config
     * @param list<ReportedPayment> $payments
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function reportPayments(array $config, array $payments): array;

    /**
     * Files an invoice or a credit note to a business abroad. Filing again
     * one the provider already holds gives back its id.
     *
     * @param array<string, mixed> $config
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function reportForeignInvoice(array $config, ReportedInvoice $invoice): array;

    /**
     * Files money received on an invoice to a business abroad, or paid back
     * on a credit note.
     *
     * @param array<string, mixed> $config
     * @param string               $number the invoice's number, as reported
     * @param DateTimeImmutable    $date   the invoice's date, as reported
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function reportForeignPayment(array $config, string $number, DateTimeImmutable $date, ReportedPayment $payment): array;

    /**
     * Files a purchase from a business abroad, the company being the buyer.
     * No payment follows: the money paid on a purchase is not reported.
     *
     * @param array<string, mixed> $config
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function reportForeignPurchase(array $config, ReportedPurchase $purchase): array;

    /**
     * Marks an invoice sent through the provider as paid, for the amount
     * received — the status the tax administration reads the VAT due on
     * payment from.
     *
     * @param array<string, mixed> $config
     * @param string               $invoiceReference the provider's id for the invoice sent
     *
     * @return list<string> the provider's id for the status sent
     *
     * @throws RuntimeException
     */
    public function reportPaymentReceived(array $config, string $invoiceReference, ReportedPayment $payment): array;

    /**
     * Tells the supplier of an invoice received through the provider that
     * it was paid, and how much.
     *
     * @param array<string, mixed> $config
     * @param string               $invoiceReference the provider's id for the invoice received
     * @param string               $amount           in major units, "120.00"
     *
     * @return list<string> the provider's id for the status sent
     *
     * @throws RuntimeException
     */
    public function reportPaymentSent(array $config, string $invoiceReference, DateTimeImmutable $date, string $currency, string $amount): array;
}
