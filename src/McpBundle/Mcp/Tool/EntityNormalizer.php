<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\McpBundle\Mcp\Tool;

use Augias\BillBundle\Entity\Bill;
use Augias\CatalogBundle\Entity\Product;
use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\CoreBundle\Entity\LineInterface;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\QuoteBundle\Entity\Quote;
use Augias\TaxBundle\Entity\InvoiceTax;
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Entity\Tax;
use Augias\TaxBundle\Entity\TaxIdentifier;
use BackedEnum;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use DateTimeInterface;
use Mcp\Exception\ToolCallException;
use Money\Money;

/**
 * Normalises business entities to plain arrays suitable for MCP tool results.
 * Kept intentionally narrow — only fields that AI agents legitimately need.
 */
final class EntityNormalizer
{
    /**
     * @return array<string, mixed>
     */
    public function normalize(object $entity): array
    {
        return match (true) {
            $entity instanceof Invoice => $this->invoice($entity),
            $entity instanceof CreditNote => $this->creditNote($entity),
            $entity instanceof Product => $this->product($entity),
            $entity instanceof Bill => $this->bill($entity),
            $entity instanceof RecurringInvoice => $this->recurringInvoice($entity),
            $entity instanceof Quote => $this->quote($entity),
            $entity instanceof Client => $this->client($entity),
            $entity instanceof Contact => $this->contact($entity),
            $entity instanceof Payment => $this->payment($entity),
            $entity instanceof PaymentMethod => $this->paymentMethod($entity),
            $entity instanceof Tax => $this->tax($entity),
            $entity instanceof TaxIdentifier => $this->taxIdentifier($entity),
            default => throw new ToolCallException(sprintf(
                'Unsupported entity type "%s". Add a dedicated serializer before exposing it via MCP.',
                $entity::class,
            )),
        };
    }

    /**
     * @param iterable<object> $entities
     *
     * @return list<array<string, mixed>>
     */
    public function normalizeMany(iterable $entities): array
    {
        $result = [];

        foreach ($entities as $entity) {
            $result[] = $this->normalize($entity);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function invoice(Invoice $invoice): array
    {
        $discount = $invoice->getDiscount();
        $currency = $invoice->getClient()?->getCurrencyCode();

        return [
            'id' => $invoice->getId()?->toRfc4122(),
            'invoice_number' => $invoice->getInvoiceId(),
            'status' => $invoice->getStatus()?->value,
            'client' => $this->clientSummary($invoice->getClient()),
            'currency' => $currency,
            'total' => $this->bigNumber($invoice->getTotal()),
            'base_total' => $this->bigNumber($invoice->getBaseTotal()),
            'balance' => $this->bigNumber($invoice->getBalance()),
            'tax' => $this->bigNumber($invoice->getTax()),
            'withholding_amount' => $this->bigNumber($invoice->getWithholdingAmount()),
            'amount_payable' => $this->bigNumber($invoice->getPayableAmount()),
            'discount' => [
                'type' => $discount->getType(),
                'value_money' => $this->bigNumber($discount->getValueMoney()),
                'value_percentage' => $discount->getValuePercentage(),
            ],
            'invoice_date' => $this->date($invoice->getInvoiceDate()),
            'due' => $this->date($invoice->getDue()),
            'paid_date' => $this->date($invoice->getPaidDate()),
            'created' => $this->date($invoice->getCreated()),
            'subject' => $invoice->getSubject(),
            'terms' => $invoice->getTerms(),
            'notes' => $invoice->getNotes(),
            'lines' => $this->lines($invoice->getLines()->toArray()),
            'invoice_taxes' => $this->invoiceTaxes($invoice->getInvoiceTaxes()->toArray()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recurringInvoice(RecurringInvoice $invoice): array
    {
        $options = $invoice->getRecurringOptions();

        return [
            'id' => $invoice->getId()?->toRfc4122(),
            'status' => $invoice->getStatus()?->value,
            'client' => $this->clientSummary($invoice->getClient()),
            'currency' => $invoice->getClient()?->getCurrencyCode(),
            'total' => $this->bigNumber($invoice->getTotal()),
            'base_total' => $this->bigNumber($invoice->getBaseTotal()),
            'tax' => $this->bigNumber($invoice->getTax()),
            'withholding_amount' => $this->bigNumber($invoice->getWithholdingAmount()),
            'amount_payable' => $this->bigNumber($invoice->getPayableAmount()),
            'date_start' => $this->date($invoice->getDateStart()),
            'date_end' => $this->date($invoice->getDateEnd()),
            'schedule' => [
                'type' => $options->getType()->value,
                'days' => $options->getDays(),
                'end_type' => $options->getEndType()->value,
                'end_date' => $this->date($options->getEndDate()),
                'end_occurrence' => $options->getEndOccurrence(),
            ],
            'generated_invoice_count' => $invoice->getInvoices()->count(),
            'subject' => $invoice->getSubject(),
            'terms' => $invoice->getTerms(),
            'notes' => $invoice->getNotes(),
            'created' => $this->date($invoice->getCreated()),
            'lines' => $this->lines($invoice->getLines()->toArray()),
            'invoice_taxes' => $this->invoiceTaxes($invoice->getInvoiceTaxes()->toArray()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function quote(Quote $quote): array
    {
        return [
            'id' => $quote->getId()?->toRfc4122(),
            'quote_number' => $quote->getQuoteId(),
            'status' => $quote->getStatus()?->value,
            'client' => $this->clientSummary($quote->getClient()),
            'currency' => $quote->getClient()?->getCurrencyCode(),
            'total' => $this->bigNumber($quote->getTotal()),
            'base_total' => $this->bigNumber($quote->getBaseTotal()),
            'tax' => $this->bigNumber($quote->getTax()),
            'withholding_amount' => $this->bigNumber($quote->getWithholdingAmount()),
            'amount_payable' => $this->bigNumber($quote->getPayableAmount()),
            'due' => $this->date($quote->getDue()),
            'created' => $this->date($quote->getCreated()),
            'subject' => $quote->getSubject(),
            'terms' => $quote->getTerms(),
            'notes' => $quote->getNotes(),
            'lines' => $this->lines($quote->getLines()->toArray()),
            'invoice_taxes' => $this->invoiceTaxes($quote->getInvoiceTaxes()->toArray()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function creditNote(CreditNote $creditNote): array
    {
        $allocated = BigDecimal::zero();
        $allocations = [];

        foreach ($creditNote->getAllocations() as $allocation) {
            $allocated = $allocated->plus($allocation->getAmount());
            $allocations[] = [
                'id' => $allocation->getId()?->toRfc4122(),
                'kind' => $allocation->getKind()->value,
                'amount' => $this->bigNumber($allocation->getAmount()),
                'invoice_id' => $allocation->getInvoice()?->getId()?->toRfc4122(),
                'invoice_number' => $allocation->getInvoice()?->getInvoiceId(),
                'allocated_on' => $this->date($allocation->getAllocatedOn()),
                'notes' => $allocation->getNotes(),
            ];
        }

        return [
            'id' => $creditNote->getId()?->toRfc4122(),
            'credit_note_number' => $creditNote->isNumbered() ? $creditNote->getCreditNoteId() : null,
            'status' => $creditNote->getStatus()->value,
            'reason' => $creditNote->getReason()?->value,
            'client' => $this->clientSummary($creditNote->getClient()),
            'currency' => $creditNote->getClient()->getCurrencyCode(),
            'credited_invoice' => $creditNote->getCreditedInvoice() instanceof Invoice ? [
                'id' => $creditNote->getCreditedInvoice()->getId()?->toRfc4122(),
                'invoice_number' => $creditNote->getCreditedInvoice()->getInvoiceId(),
            ] : null,
            'period_start' => $creditNote->getCreditedPeriodStart()?->format('Y-m-d'),
            'period_end' => $creditNote->getCreditedPeriodEnd()?->format('Y-m-d'),
            'total' => $this->bigNumber($creditNote->getTotal()),
            'base_total' => $this->bigNumber($creditNote->getBaseTotal()),
            'tax' => $this->bigNumber($creditNote->getTax()),
            // What is still owed to the client: neither set against an
            // invoice nor refunded.
            'remaining' => $this->bigNumber($creditNote->getTotal()->toBigDecimal()->minus($allocated)),
            'credit_note_date' => $this->date($creditNote->getCreditNoteDate()),
            'issued_at' => $this->date($creditNote->getIssuedAt()),
            'subject' => $creditNote->getSubject(),
            'terms' => $creditNote->getTerms(),
            'notes' => $creditNote->getNotes(),
            'lines' => $this->lines($creditNote->getLines()->toArray()),
            'allocations' => $allocations,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bill(Bill $bill): array
    {
        $payments = [];

        foreach ($bill->getPayments() as $payment) {
            $payments[] = [
                'id' => $payment->getId()?->toRfc4122(),
                'amount' => $this->bigNumber($payment->getAmount()),
                'paid_date' => $this->date($payment->getPaidDate()),
                'method' => $payment->getMethod()->value,
                'reference' => $payment->getReference(),
            ];
        }

        $credits = [];

        // A credit note: how it was used. A purchase: the credit notes set against it.
        foreach ($bill->isCreditNote() ? $bill->getCreditUses() : $bill->getCreditOffsets() as $credit) {
            $credits[] = [
                'kind' => $credit->getKind()->value,
                'amount' => $this->bigNumber($credit->getAmount()),
                'date' => $this->date($credit->getAllocatedOn()),
                'credit_note_id' => $credit->getCreditNote()->getId()?->toRfc4122(),
                'bill_id' => $credit->getBill()?->getId()?->toRfc4122(),
            ];
        }

        return [
            'id' => $bill->getId()?->toRfc4122(),
            // "credit_note": the supplier's credit note; its balance is what is left to use.
            'kind' => $bill->getKind()->value,
            'credited_bill_id' => $bill->getCreditedBill()?->getId()?->toRfc4122(),
            'bill_number' => $bill->getBillNumber(),
            'status' => $bill->getStatus()->value,
            'supplier' => $this->clientSummary($bill->getSupplier()),
            'currency' => $bill->getCurrencyCode(),
            // In the minor unit, VAT included; tax_amount is the VAT in it.
            'total_amount' => $this->bigNumber($bill->getTotalAmount()),
            'tax_amount' => $this->bigNumber($bill->getTaxAmount()),
            'net_amount' => $this->bigNumber($bill->getNetAmount()),
            'balance' => $bill->getBalance()->getAmount(),
            'supply_type' => $bill->getSupplyType()->value,
            'supplier_vat_on_debits' => $bill->isSupplierVatOnDebits(),
            'stripe_fees' => $bill->isStripeFees(),
            'issue_date' => $this->date($bill->getIssueDate()),
            'received_date' => $this->date($bill->getReceivedDate()),
            'due_date' => $this->date($bill->getDueDate()),
            'category' => $bill->getCategory() !== null ? ['id' => $bill->getCategory()->getId()?->toRfc4122(), 'name' => $bill->getCategory()->getName()] : null,
            'notes' => $bill->getNotes(),
            'received_invoice_id' => $bill->getElectronicInvoiceReceipt()?->getId()?->toRfc4122(),
            'has_document' => $bill->getDocumentPath() !== null,
            'payments' => $payments,
            'credits' => $credits,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function product(Product $product): array
    {
        return [
            'id' => $product->getId()?->toRfc4122(),
            'name' => $product->getName(),
            'description' => $product->getDescription(),
            'reference' => $product->getReference(),
            'type' => $product->getType()->value,
            'unit' => $product->getUnit()->value,
            // In the minor unit of the client's currency, as on a line.
            'sale_price' => $this->bigNumber($product->getSalePrice()),
            'purchase_price' => $this->bigNumber($product->getPurchasePrice()),
            'tax' => $product->getTax() instanceof Tax ? [
                'id' => $product->getTax()->getId()->toRfc4122(),
                'name' => $product->getTax()->getName(),
                'rate' => $product->getTax()->getRate(),
            ] : null,
            'category' => $product->getCategory() !== null ? ['id' => $product->getCategory()->getId()?->toRfc4122(), 'name' => $product->getCategory()->getName()] : null,
            'active' => $product->isActive(),
        ];
    }

    /**
     * @param list<LineInterface> $lines
     *
     * @return list<array<string, mixed>>
     */
    private function lines(array $lines): array
    {
        $result = [];

        foreach ($lines as $line) {
            $result[] = [
                'id' => $line->getId()->toRfc4122(),
                'description' => $line->getDescription(),
                'price' => $this->bigNumber($line->getPrice()),
                'qty' => $this->bigNumber($line->getQty()),
                'unit' => $line->getUnit()->value,
                'total' => $this->bigNumber($line->getTotal()),
                'supply_type' => $line->getSupplyType()->value,
                // A line of text only: no price, no quantity, in no total.
                'note' => $line->isNote(),
                // Re-invoiced at cost: outside turnover, carries no tax.
                'disbursement' => $line->isDisbursement(),
                'taxes' => array_values(array_map(
                    $this->lineTax(...),
                    $line->getTaxes()->toArray(),
                )),
            ];
        }

        return $result;
    }

    /**
     * @param list<InvoiceTax> $invoiceTaxes
     *
     * @return list<array<string, mixed>>
     */
    private function invoiceTaxes(array $invoiceTaxes): array
    {
        $rows = [];

        foreach ($invoiceTaxes as $invoiceTax) {
            $rows[] = [
                'id' => $invoiceTax->getId()?->toRfc4122(),
                'tax_id' => $invoiceTax->getTax()?->getId()?->toRfc4122(),
                'name' => $invoiceTax->getNameSnapshot(),
                'rate' => $invoiceTax->getRateSnapshot(),
                'category' => $invoiceTax->getCategorySnapshot()->value,
                'direction' => $invoiceTax->getDirection()->value,
                'sequence' => $invoiceTax->getSequence(),
                'amount' => $this->bigNumber($invoiceTax->getAmount()),
                'note' => $invoiceTax->getNote(),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function lineTax(LineTax $lineTax): array
    {
        return [
            'id' => $lineTax->getId()?->toRfc4122(),
            'tax_id' => $lineTax->getTax()?->getId()?->toRfc4122(),
            'name' => $lineTax->getNameSnapshot(),
            'rate' => $lineTax->getRateSnapshot(),
            'type' => $lineTax->getTypeSnapshot()->value,
            'category' => $lineTax->getCategorySnapshot()->value,
            'compound' => $lineTax->isCompound(),
            'sequence' => $lineTax->getSequence(),
            'amount' => $this->bigNumber($lineTax->getAmount()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function client(Client $client): array
    {
        $status = $client->getStatus();

        return [
            'id' => $client->getId()?->toRfc4122(),
            'name' => $client->getName(),
            'status' => $status instanceof BackedEnum ? $status->value : $status,
            'website' => $client->getWebsite(),
            // One record can be both: invoiced (client) and invoicing the company (supplier).
            'is_client' => $client->isClient(),
            'is_supplier' => $client->isSupplier(),
            'is_company' => $client->isCompany(),
            'addresses' => array_values(array_map(static fn (Address $address): array => [
                'id' => $address->getId()?->toRfc4122(),
                'street1' => $address->getStreet1(),
                'street2' => $address->getStreet2(),
                'city' => $address->getCity(),
                'zip' => $address->getZip(),
                'state' => $address->getState(),
                'country' => $address->getCountry(),
            ], $client->getAddresses()->toArray())),
            'currency' => $client->getCurrencyCode(),
            'tax_identifiers' => array_values(array_map(
                $this->taxIdentifier(...),
                $client->getTaxIdentifiers()->toArray(),
            )),
            'created' => $this->date($client->getCreated()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function taxIdentifier(TaxIdentifier $taxIdentifier): array
    {
        return [
            'id' => $taxIdentifier->getId()?->toRfc4122(),
            'label' => $taxIdentifier->getLabel(),
            'value' => $taxIdentifier->getValue(),
            'primary' => $taxIdentifier->isPrimary(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function clientSummary(?Client $client): ?array
    {
        if (! $client instanceof Client) {
            return null;
        }

        return [
            'id' => $client->getId()?->toRfc4122(),
            'name' => $client->getName(),
            'currency' => $client->getCurrencyCode(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contact(Contact $contact): array
    {
        return [
            'id' => $contact->getId()?->toRfc4122(),
            'first_name' => $contact->getFirstName(),
            'last_name' => $contact->getLastName(),
            'email' => $contact->getEmail(),
            'client' => $this->clientSummary($contact->getClient()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payment(Payment $payment): array
    {
        $status = $payment->getStatus();

        return [
            'id' => $payment->getId()?->toRfc4122(),
            'status' => $status instanceof BackedEnum ? $status->value : $status,
            'method' => $payment->getMethod()?->getName(),
            'amount' => $this->money($payment->getAmount()),
            'invoice_id' => $payment->getInvoice()?->getId()?->toRfc4122(),
            'client_id' => $payment->getClient()?->getId()?->toRfc4122(),
            'created' => $this->date($payment->getCreated()),
            'completed' => $this->date($payment->getCompleted()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentMethod(PaymentMethod $method): array
    {
        return [
            'id' => $method->getId()?->toRfc4122(),
            'name' => $method->getName(),
            'gateway_name' => $method->getGatewayName(),
            'enabled' => $method->isEnabled(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tax(Tax $tax): array
    {
        return [
            'id' => $tax->getId()->toRfc4122(),
            'name' => $tax->getName(),
            'rate' => $tax->getRate(),
            'type' => $tax->getType(),
            'category' => $tax->getCategory()->value,
            'compound' => $tax->isCompound(),
        ];
    }

    /**
     * @return array{amount: string, currency: string}|null
     */
    private function money(?Money $money): ?array
    {
        if (! $money instanceof Money) {
            return null;
        }

        return [
            'amount' => $money->getAmount(),
            'currency' => $money->getCurrency()->getCode(),
        ];
    }

    private function bigNumber(?BigNumber $number): ?string
    {
        return $number?->__toString();
    }

    private function date(?DateTimeInterface $date): ?string
    {
        return $date?->format(DateTimeInterface::ATOM);
    }
}
