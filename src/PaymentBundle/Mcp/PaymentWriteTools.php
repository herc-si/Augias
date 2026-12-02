<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\PaymentBundle\Mcp;

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Contracts\CashRegisterGateInterface;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Model\Graph as InvoiceGraph;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\InvoiceBundle\Service\InvoiceSettlement;
use Augias\McpBundle\Mcp\Attribute\McpScopeRequired;
use Augias\McpBundle\Mcp\McpScopeGuard;
use Augias\McpBundle\Mcp\Tool\EntityNormalizer;
use Augias\McpBundle\Mcp\Tool\UlidParser;
use Augias\McpBundle\Security\McpScope;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\PaidDate;
use Augias\PaymentBundle\Repository\PaymentMethodRepository;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Workflow\WorkflowInterface;

final readonly class PaymentWriteTools
{
    public function __construct(
        private InvoiceRepository $invoiceRepository,
        private PaymentMethodRepository $paymentMethodRepository,
        private EntityManagerInterface $entityManager,
        private EntityNormalizer $normalizer,
        #[Autowire(service: 'state_machine.invoice')]
        private WorkflowInterface $invoiceWorkflow,
        private McpScopeGuard $scopeGuard,
        private CashRegisterGateInterface $cashRegister,
        private InvoiceSettlement $settlement,
    ) {
    }

    /**
     * Record a payment against an invoice. Uses the offline payment gateway.
     * Auto-transitions the invoice to "paid" when the balance is covered.
     *
     * @param string      $invoice_id Invoice ULID
     * @param int         $amount     Amount in minor units (e.g. cents)
     * @param string      $currency   ISO 4217 currency code (must match the invoice's currency)
     * @param string|null $reference  Optional reference (e.g. bank transaction ID)
     * @param string|null $notes      Optional notes
     * @param string|null $paid_date  The day the money came in, YYYY-MM-DD (defaults to today, never in the future)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'record_payment', description: 'Record an offline payment against an invoice, dated the day the money came in (paid_date, today by default); it is marked paid once nothing is owed, so a part payment leaves the rest due.')]
    #[McpScopeRequired(McpScope::Write)]
    public function recordPayment(
        string $invoice_id,
        int $amount,
        string $currency,
        ?string $reference = null,
        ?string $notes = null,
        ?string $paid_date = null,
    ): array {
        $this->scopeGuard->require(McpScope::Write);

        if ($amount <= 0) {
            throw new ToolCallException('amount must be greater than zero.');
        }

        $invoice = $this->invoiceRepository->find(UlidParser::parse($invoice_id, 'invoice_id'));

        if (! $invoice instanceof Invoice) {
            throw new ToolCallException(sprintf('Invoice %s not found.', $invoice_id));
        }

        $client = $invoice->getClient();
        $invoiceCurrency = $client?->getCurrencyCode();

        if ($invoiceCurrency === null) {
            throw new ToolCallException('Invoice has no resolvable currency.');
        }

        if (strtoupper($currency) !== strtoupper($invoiceCurrency)) {
            throw new ToolCallException(sprintf(
                'Payment currency "%s" does not match invoice currency "%s".',
                $currency,
                $invoiceCurrency,
            ));
        }

        if ($this->cashRegister->refusesPaymentFrom($invoice->getCompany(), $client)) {
            throw new ToolCallException('The company is VAT-registered and does not keep its books in Augias: the payment of a private customer cannot be recorded until an accounting regime is chosen (French tax code, art. 286, I, 3° bis).');
        }

        // Reject overpayment so the MCP tool matches the behaviour of the
        // Prepare action (src/PaymentBundle/Action/Prepare.php).
        $balance = $invoice->getBalance();

        if ($balance->isLessThan($amount)) {
            throw new ToolCallException(sprintf(
                'Payment amount %d exceeds invoice balance %s.',
                $amount,
                $balance->__toString(),
            ));
        }

        if (! $this->invoiceWorkflow->can($invoice, InvoiceGraph::TRANSITION_PAY)) {
            throw new ToolCallException(sprintf(
                '"pay" transition cannot be applied to invoice in status "%s".',
                $invoice->getStatus()?->value ?? 'unknown',
            ));
        }

        // The day the money came in, which the books record: a transfer
        // received last week and entered today landed on today (02/12/2026).
        $paidOn = PaidDate::parse($paid_date, CarbonImmutable::today());

        if (! $paidOn instanceof DateTimeImmutable) {
            throw new ToolCallException(sprintf('paid_date "%s" must be a date (YYYY-MM-DD) that is not in the future.', $paid_date));
        }

        $offlineMethod = $this->paymentMethodRepository->findOneBy(['factoryName' => PaymentMethod::FACTORY_OFFLINE]);

        if (! $offlineMethod instanceof PaymentMethod) {
            throw new ToolCallException('Offline payment method is not configured for this company.');
        }

        $payment = new Payment();
        $payment->setTotalAmount($amount);
        $payment->setCurrencyCode(strtoupper($currency));
        $payment->setReference($reference);
        $payment->setNotes($notes);
        $payment->setMethod($offlineMethod);
        $payment->setInvoice($invoice);

        if ($client instanceof Client) {
            $payment->setClient($client);
        }

        $payment->setStatus(PaymentStatus::Captured);
        $payment->setCompleted($paidOn);
        // Company is bound from the invoice; never accept client-supplied company.
        $payment->setCompany($invoice->getCompany());

        $this->entityManager->persist($payment);
        $this->entityManager->flush();

        // Paid once nothing is owed, not at the first payment: a part payment
        // closed the invoice, its balance still due (test instance,
        // 01/12/2026), and the rest could no longer be recorded.
        $this->settlement->refresh($invoice);
        $this->entityManager->flush();

        return $this->normalizer->normalize($payment);
    }
}
