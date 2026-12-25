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

namespace Augias\BillBundle\Mcp;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillCreditKind;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Manager\BillCreditManager;
use Augias\BillBundle\Manager\BillManager;
use Augias\BillBundle\Manager\BillPaymentManager;
use Augias\BillBundle\Repository\BillRepository;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Repository\ClientRepository;
use Augias\CoreBundle\Entity\Category;
use Augias\CoreBundle\Enum\CategoryUsage;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\CoreBundle\Repository\CategoryRepository;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\ElectronicInvoicingBundle\Enum\ReceiptResponse;
use Augias\ElectronicInvoicingBundle\Enum\ResponseReason;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceReceiptManagerInterface;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicInvoiceReceiptRepository;
use Augias\McpBundle\Mcp\Attribute\McpScopeRequired;
use Augias\McpBundle\Mcp\McpScopeGuard;
use Augias\McpBundle\Mcp\Tool\EntityNormalizer;
use Augias\McpBundle\Mcp\Tool\UlidParser;
use Augias\McpBundle\Security\McpScope;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigInteger;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use InvalidArgumentException;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The buying side: purchases (supplier invoices) entered by hand or taken from
 * an invoice received on the electronic invoicing platform, their payments,
 * and the answer given to the supplier.
 */
final readonly class PurchaseTools
{
    public function __construct(
        private BillRepository $billRepository,
        private ClientRepository $clientRepository,
        private CategoryRepository $categoryRepository,
        private ElectronicInvoiceReceiptRepository $receiptRepository,
        private ElectronicInvoiceReceiptManagerInterface $receiptManager,
        private BillManager $billManager,
        private BillPaymentManager $billPaymentManager,
        private BillCreditManager $billCreditManager,
        private SystemConfig $systemConfig,
        private EntityManagerInterface $entityManager,
        private EntityNormalizer $normalizer,
        private ValidatorInterface $validator,
        private TranslatorInterface $translator,
        #[Autowire(service: 'state_machine.bill')]
        private WorkflowInterface $billWorkflow,
        private McpScopeGuard $scopeGuard,
    ) {
    }

    /**
     * Enter a purchase (supplier invoice) as a draft. Confirm it with
     * apply_bill_transition "confirm" once checked.
     *
     * @param int|string  $total_amount           Total including tax, in the minor unit (e.g. cents)
     * @param string|null $supplier_id            Supplier ULID (a client record marked as supplier)
     * @param string|null $supplier_name          Name of the supplier, when supplier_id is not given: the one of that name, or a new one
     * @param int|string|null $tax_amount         VAT the supplier charged, included in the total, in the minor unit; give it in VAT franchise too (not deducted, but a purchase from abroad without it owes VAT)
     * @param string|null $bill_number            The supplier's invoice number
     * @param string|null $issue_date             ISO-8601 date of the supplier's invoice
     * @param string|null $due_date               ISO-8601 due date
     * @param string|null $currency               ISO 4217 code; defaults to the supplier's currency, then EUR
     * @param string      $supply_type            "services" (default) or "goods": decides when the VAT is deductible
     * @param bool        $supplier_vat_on_debits The supplier opted for VAT on debits (services only)
     * @param string|null $category_id            Purchase category ULID
     * @param string|null $notes                  Notes
     * @param bool        $allow_duplicate        Enter it even though this supplier's number is already recorded at that date
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_bill', description: 'Enter a purchase (supplier invoice) as a draft: supplier, total incl. tax and VAT in the minor unit, dates (received_date: the day it reached the company, today if left out), supplier invoice number. kind "credit_note" for a supplier credit note (amounts positive), with credited_bill_id for the purchase it corrects. An invoice already recorded is refused, unless allow_duplicate is true. Confirm it with apply_bill_transition.')]
    #[McpScopeRequired(McpScope::Write)]
    public function createBill(
        int | string $total_amount,
        ?string $supplier_id = null,
        ?string $supplier_name = null,
        int | string | null $tax_amount = null,
        ?string $bill_number = null,
        ?string $issue_date = null,
        ?string $due_date = null,
        ?string $received_date = null,
        ?string $currency = null,
        string $supply_type = 'services',
        bool $supplier_vat_on_debits = false,
        ?string $category_id = null,
        ?string $notes = null,
        string $kind = 'invoice',
        ?string $credited_bill_id = null,
        bool $allow_duplicate = false,
    ): array {
        $this->scopeGuard->require(McpScope::Write);

        $bill = $this->newBill($total_amount, $supplier_id, $supplier_name, $tax_amount, $bill_number, $issue_date, $due_date, $received_date, $currency, $supply_type, $supplier_vat_on_debits, $category_id, $notes, $kind, $credited_bill_id, $allow_duplicate);

        // As on the form, where any client can be picked: a client who also
        // sells to the company becomes a supplier too.
        $bill->getSupplier()->setIsSupplier(true);

        $this->entityManager->persist($bill->getSupplier());
        $this->entityManager->persist($bill);
        $this->entityManager->flush();

        return $this->normalizer->normalize($bill);
    }

    /**
     * Why create_bill would refuse these arguments, if it would: nothing is
     * saved.
     *
     * @param array<string, mixed> $arguments
     */
    public function creationProblem(array $arguments): ?string
    {
        $text = static fn (string $key): ?string => \is_scalar($arguments[$key] ?? null) ? (string) $arguments[$key] : null;

        try {
            $this->newBill(
                $text('total_amount') ?? '',
                $text('supplier_id'),
                $text('supplier_name'),
                $text('tax_amount'),
                $text('bill_number'),
                $text('issue_date'),
                $text('due_date'),
                $text('received_date'),
                $text('currency'),
                $text('supply_type') ?? 'services',
                true === ($arguments['supplier_vat_on_debits'] ?? false),
                $text('category_id'),
                $text('notes'),
                $text('kind') ?? 'invoice',
                $text('credited_bill_id'),
                false,
            );
        } catch (ToolCallException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * Why apply_bill_transition would refuse, if it would.
     */
    public function transitionProblem(string $bill_id, string $transition): ?string
    {
        try {
            $this->assertTransition($this->bill($bill_id), $transition);
        } catch (ToolCallException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * Why the built-in assistant does not change this purchase, if it does
     * not: it changes supplier credit notes still in draft, nothing else.
     */
    public function creditNoteChangeProblem(string $bill_id): ?string
    {
        try {
            $bill = $this->bill($bill_id);
        } catch (ToolCallException $exception) {
            return $exception->getMessage();
        }

        return $bill->isCreditNote() && BillStatus::Draft === $bill->getStatus()
            ? null
            : 'here the assistant only changes a supplier credit note that is still a draft. Any other purchase is changed on its page in Augias.';
    }

    /**
     * Why record_bill_payment would refuse, if it would.
     */
    public function paymentProblem(string $bill_id, int | string $amount): ?string
    {
        try {
            $this->payable($this->bill($bill_id), $amount);
        } catch (ToolCallException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * The purchase the arguments describe, checked and not saved.
     */
    private function newBill(
        int | string $total_amount,
        ?string $supplier_id,
        ?string $supplier_name,
        int | string | null $tax_amount,
        ?string $bill_number,
        ?string $issue_date,
        ?string $due_date,
        ?string $received_date,
        ?string $currency,
        string $supply_type,
        bool $supplier_vat_on_debits,
        ?string $category_id,
        ?string $notes,
        string $kind,
        ?string $credited_bill_id,
        bool $allow_duplicate,
    ): Bill {
        $supplier = $this->supplier($supplier_id, $supplier_name);

        $bill = new Bill();
        $bill->setSupplier($supplier);
        $bill->setKind(BillKind::tryFrom($kind) ?? throw new ToolCallException('kind must be "invoice" or "credit_note".'));

        if (null !== $credited_bill_id) {
            $credited = $this->bill($credited_bill_id);

            if (! $bill->isCreditNote() || $credited->isCreditNote() || $credited->getSupplier() !== $supplier) {
                throw new ToolCallException('credited_bill_id is the supplier\'s purchase a credit note corrects.');
            }

            $bill->setCreditedBill($credited);
        }
        $bill->setCurrencyCode(strtoupper($currency ?? $supplier->getCurrencyCode() ?? 'EUR'));

        // A supplier created here takes its first purchase's currency, or it
        // would take the company's when saved, and its credit notes, in that
        // one, could no longer be set against the purchase.
        if (null === $supplier->getCurrencyCode()) {
            $supplier->setCurrencyCode($bill->getCurrencyCode());
        }
        $bill->setTotalAmount($this->amount($total_amount, 'total_amount') ?? throw new ToolCallException('total_amount is required.'));
        $bill->setBillNumber($bill_number);
        $bill->setIssueDate($issue_date !== null ? $this->date($issue_date) : CarbonImmutable::today());
        $bill->setDueDate($due_date !== null ? $this->date($due_date) : null);
        if (null !== $received_date) {
            $bill->setReceivedDate($this->date($received_date));
        }
        $bill->setNotes($notes);
        $bill->setCategory($this->category($category_id));

        // In franchise en base too: nothing is deducted, but a purchase from
        // abroad that bears no VAT owes it (CGI art. 283-2).
        $bill->setTaxAmount($this->amount($tax_amount, 'tax_amount'));
        $bill->setSupplyType(SupplyType::tryFrom($supply_type) ?? throw new ToolCallException('supply_type must be "services" or "goods".'));

        if (! $this->systemConfig->isVatExempt()) {
            $bill->setSupplierVatOnDebits($supplier_vat_on_debits);
        }

        $errors = $this->validator->validate($bill);

        if (\count($errors) > 0) {
            $messages = [];

            foreach ($errors as $error) {
                $messages[] = sprintf('%s: %s', $error->getPropertyPath(), $error->getMessage());
            }

            throw new ToolCallException(sprintf('Validation failed: %s', implode('; ', $messages)));
        }

        if (! $allow_duplicate) {
            $this->assertNotRecorded($bill, null !== $issue_date);
        }

        return $bill;
    }

    /**
     * The same invoice twice would be paid, and its VAT deducted, twice.
     */
    private function assertNotRecorded(Bill $bill, bool $dated): void
    {
        // A supplier not saved yet has no purchase.
        if (! $this->entityManager->contains($bill->getSupplier())) {
            return;
        }

        $sought = new Bill()
            ->setSupplier($bill->getSupplier())
            ->setBillNumber($bill->getBillNumber())
            ->setKind($bill->getKind())
            // Today's date, set when none is given, says nothing of the invoice's.
            ->setIssueDate($dated ? $bill->getIssueDate() : null);
        $sought->setCompany($bill->getSupplier()->getCompany());
        $recorded = $this->billRepository->findTwin($sought);

        if ($recorded instanceof Bill) {
            throw new ToolCallException(sprintf(
                'This supplier\'s number %s is already recorded: purchase %s, dated %s, status %s. To confirm or pay it, use that id. Otherwise nothing is to be entered.',
                $recorded->getBillNumber(),
                $recorded->getId()?->toRfc4122(),
                $recorded->getIssueDate()?->format('Y-m-d') ?? 'unknown',
                $recorded->getStatus()->value,
            ));
        }
    }

    private function assertTransition(Bill $bill, string $transition): void
    {
        if (! $this->billWorkflow->can($bill, $transition)) {
            throw new ToolCallException(sprintf('Transition "%s" is not enabled for a purchase in status "%s".', $transition, $bill->getStatus()->value));
        }
    }

    /**
     * The amount of a payment this purchase can take.
     */
    private function payable(Bill $bill, int | string $amount): BigInteger
    {
        // A draft is confirmed on the way (« je l'ai payé », 09/12/2026):
        // asked to confirm it, then to pay it, the assistant went round in
        // circles. One the workflow would not confirm is refused here.
        if (BillStatus::Draft === $bill->getStatus() && ! $this->billWorkflow->can($bill, 'confirm')) {
            throw new ToolCallException('This draft purchase cannot be confirmed as it stands, so it takes no payment: complete it on the screen first.');
        }

        // As on the screen, which has no payment form for the others.
        if (\in_array($bill->getStatus(), [BillStatus::Cancelled, BillStatus::Archived], true)) {
            throw new ToolCallException(sprintf('A purchase in status "%s" takes no payment.', $bill->getStatus()->value));
        }

        if ($bill->isCreditNote()) {
            throw new ToolCallException('A credit note is not paid: see use_supplier_credit_note.');
        }

        $paid = $this->amount($amount, 'amount') ?? throw new ToolCallException('amount is required.');
        $left = BigInteger::of($bill->getBalance()->getAmount());

        if (! $paid->isPositive()) {
            throw new ToolCallException('The amount must be above zero.');
        }

        if ($paid->isGreaterThan($left)) {
            throw new ToolCallException(sprintf('The amount is more than what is left to pay on this purchase (%s, in the minor unit).', (string) $left));
        }

        return $paid;
    }

    /**
     * Move a purchase through its workflow.
     *
     * @param string $bill_id    Purchase ULID
     * @param string $transition One of: confirm, cancel, overdue, pay, reopen, archive, edit
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'apply_bill_transition', description: 'Apply a workflow transition to a purchase: confirm (draft to pending), cancel, reopen, archive, edit (back to draft).')]
    #[McpScopeRequired(McpScope::Write)]
    public function applyBillTransition(string $bill_id, string $transition): array
    {
        $this->scopeGuard->require(McpScope::Write);

        $bill = $this->bill($bill_id);

        $this->assertTransition($bill, $transition);
        $this->billWorkflow->apply($bill, $transition);
        $this->entityManager->flush();

        return $this->normalizer->normalize($bill);
    }

    /**
     * Record money paid to the supplier against a purchase. The purchase is
     * marked paid once nothing is left on it.
     *
     * @param string      $bill_id   Purchase ULID
     * @param int|string  $amount    Amount paid, in the minor unit, at most what is left to pay
     * @param string|null $paid_date ISO-8601 date (defaults to today)
     * @param string      $method    One of: bank_transfer, check, credit_card, cash, other
     * @param string|null $reference Transfer or cheque reference
     * @param string|null $notes     Notes
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'record_bill_payment', description: 'Record a payment made to a supplier against a purchase (amount in the minor unit); the purchase is marked paid once settled. A draft purchase is confirmed first, in the same call.')]
    #[McpScopeRequired(McpScope::Write)]
    public function recordBillPayment(
        string $bill_id,
        int | string $amount,
        ?string $paid_date = null,
        string $method = 'bank_transfer',
        ?string $reference = null,
        ?string $notes = null,
    ): array {
        $this->scopeGuard->require(McpScope::Write);

        $bill = $this->bill($bill_id);
        $paid = $this->payable($bill, $amount);

        if (BillStatus::Draft === $bill->getStatus()) {
            $this->billWorkflow->apply($bill, 'confirm');
            $this->entityManager->flush();
        }

        $this->billPaymentManager->recordPayment(
            $bill,
            $paid,
            $paid_date !== null ? $this->date($paid_date) : CarbonImmutable::today(),
            BillPaymentMethod::tryFrom($method) ?? throw new ToolCallException(sprintf(
                'Invalid method "%s". Valid values: %s.',
                $method,
                implode(', ', array_map(static fn (BillPaymentMethod $case): string => $case->value, BillPaymentMethod::cases())),
            )),
            $reference,
            $notes,
        );

        return $this->normalizer->normalize($bill);
    }

    /**
     * Use what is left of a supplier's credit note: set it against one of the
     * supplier's purchases still owed on ("offset", with bill_id), or record
     * the supplier paying it back ("refund"). The amount defaults to what is
     * left on the credit note — for an offset, no more than is owed.
     *
     * @param string          $credit_note_id The credit note (a purchase of kind "credit_note")
     * @param string          $use            "offset" or "refund"
     * @param string|null     $bill_id        For an offset, the purchase to set it against
     * @param int|string|null $amount         In the minor unit
     * @param string|null     $date           Y-m-d, today by default
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'use_supplier_credit_note', description: 'Use a supplier credit note (a purchase of kind "credit_note"): "offset" sets it against one of the supplier\'s purchases still owed on (bill_id), "refund" records the supplier paying it back. Amount in the minor unit, by default what is left.')]
    #[McpScopeRequired(McpScope::Write)]
    public function useSupplierCreditNote(
        string $credit_note_id,
        string $use,
        ?string $bill_id = null,
        int | string | null $amount = null,
        ?string $date = null,
        ?string $notes = null,
    ): array {
        $this->scopeGuard->require(McpScope::Write);

        $creditNote = $this->bill($credit_note_id);
        $kind = BillCreditKind::tryFrom($use) ?? throw new ToolCallException('use must be "offset" or "refund".');
        $on = null !== $date ? $this->date($date) : CarbonImmutable::today();
        $left = BigInteger::of($creditNote->getBalance()->getAmount());
        $target = null;

        if (BillCreditKind::Offset === $kind) {
            $target = null !== $bill_id ? $this->bill($bill_id) : throw new ToolCallException('bill_id is required to set the credit note against a purchase.');
            $left = BigInteger::min($left, BigInteger::of($target->getBalance()->getAmount()));
        }

        $used = $this->amount($amount, 'amount') ?? $left;

        try {
            $target instanceof Bill
                ? $this->billCreditManager->offset($creditNote, $target, $used, $on, $notes)
                : $this->billCreditManager->refund($creditNote, $used, $on, $notes);
        } catch (InvalidArgumentException $exception) {
            throw new ToolCallException($this->translator->trans($exception->getMessage(), [], null, 'en'), 0, $exception);
        }

        return $this->normalizer->normalize($creditNote);
    }

    /**
     * The purchases still owed to suppliers, the oldest due date first, with
     * the total by currency. Drafts and credit notes are not owed.
     *
     * @param int $limit Max rows (1..100); the totals cover them all
     *
     * @return array{total: int, results: list<array<string, mixed>>, count: int, total_due: list<array{currency: string, balance: string}>}
     */
    #[McpTool(name: 'list_unpaid_bills', description: 'List the purchases still to pay (pending and overdue supplier invoices, without drafts and credit notes), oldest due date first, with what is left on each and the total due by currency. Only what is still to pay: for everything bought over a year, use get_sales_and_purchases.')]
    #[McpScopeRequired(McpScope::Read)]
    public function listUnpaidBills(int $limit = 50): array
    {
        $this->scopeGuard->require(McpScope::Read);

        $bills = $this->billRepository->getUnpaidBills(null);
        $totals = [];

        foreach ($bills as $bill) {
            $totals[$bill->getCurrencyCode()] = ($totals[$bill->getCurrencyCode()] ?? BigInteger::zero())->plus($bill->getBalance()->getAmount());
        }

        return [
            'total' => \count($bills),
            'results' => array_map(static fn (Bill $bill): array => [
                'id' => $bill->getId()?->toRfc4122(),
                'supplier' => $bill->getSupplier()->getName(),
                'bill_number' => $bill->getBillNumber(),
                'status' => $bill->getStatus()->value,
                'issue_date' => $bill->getIssueDate()?->format('Y-m-d'),
                'due_date' => $bill->getDueDate()?->format('Y-m-d'),
                'currency' => $bill->getCurrencyCode(),
                'balance' => $bill->getBalance()->getAmount(),
            ], \array_slice($bills, 0, max(1, min($limit, 100)))),
            'count' => \count($bills),
            'total_due' => array_map(static fn (string $currency, BigInteger $total): array => ['currency' => $currency, 'balance' => (string) $total], array_keys($totals), $totals),
        ];
    }

    /**
     * List the invoices received on the electronic invoicing platform, with
     * the purchase each became, if any, and the answer given to the supplier.
     *
     * @param bool $unanswered_only Only those not accepted or refused yet
     * @param int  $limit           Max rows (1..100)
     *
     * @return array{total: int, count: int, results: list<array<string, mixed>>}
     */
    #[McpTool(name: 'list_received_invoices', description: 'List invoices received from suppliers on the electronic invoicing platform, with the answer given and the purchase each became.')]
    #[McpScopeRequired(McpScope::Read)]
    public function listReceivedInvoices(bool $unanswered_only = false, int $limit = 25): array
    {
        $this->scopeGuard->require(McpScope::Read);
        $limit = max(1, min($limit, 100));

        $receipts = $this->receiptRepository->createQueryBuilder('r')
            ->orderBy('r.issueDate', 'DESC')
            ->getQuery()
            ->getResult();

        $results = [];
        $total = 0;

        foreach ($receipts as $receipt) {
            if ($unanswered_only && true === $receipt->getResponse()?->isFinal()) {
                continue;
            }

            if (++$total <= $limit) {
                $results[] = $this->receipt($receipt);
            }
        }

        return ['total' => $total, 'count' => \count($results), 'results' => $results];
    }

    /**
     * Turn an invoice received on the platform into a purchase; the one
     * already made from it is returned if there is one.
     *
     * @param string $received_invoice_id Received invoice ULID (from list_received_invoices)
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'create_bill_from_received_invoice', description: 'Turn an invoice received on the electronic invoicing platform into a purchase (or return the purchase already made from it).')]
    #[McpScopeRequired(McpScope::Write)]
    public function createBillFromReceivedInvoice(string $received_invoice_id): array
    {
        $this->scopeGuard->require(McpScope::Write);

        $receipt = $this->findReceipt($received_invoice_id);
        $bill = $this->billRepository->findOneBy(['electronicInvoiceReceipt' => $receipt]);

        if (! $bill instanceof Bill) {
            $bill = $this->billManager->createFromReceipt($receipt);
        }

        return $this->normalizer->normalize($bill);
    }

    /**
     * Answer a supplier on the platform about an invoice received: accept it,
     * dispute it (it stays open), or refuse it. A dispute or a refusal needs a
     * reason code.
     *
     * @param string      $received_invoice_id Received invoice ULID
     * @param string      $response            "accepted", "disputed" or "refused"
     * @param string|null $reason              Reason code for a dispute or a refusal (e.g. MONTANTTOTAL_ERR, DOUBLE_FACT, TX_TVA_ERR, AUTRE)
     * @param string|null $comment             Free text sent to the supplier
     *
     * @return array<string, mixed>
     */
    #[McpTool(name: 'respond_to_received_invoice', description: 'Answer a supplier about a received electronic invoice: accepted, disputed or refused (the last two need a reason code such as MONTANTTOTAL_ERR, DOUBLON, TX_TVA_ERR or AUTRE).')]
    #[McpScopeRequired(McpScope::Write)]
    public function respondToReceivedInvoice(string $received_invoice_id, string $response, ?string $reason = null, ?string $comment = null): array
    {
        $this->scopeGuard->require(McpScope::Write);

        $receipt = $this->findReceipt($received_invoice_id);

        $answer = match ($response) {
            'accepted' => ReceiptResponse::Accepted,
            'disputed' => ReceiptResponse::Disputed,
            'refused' => ReceiptResponse::Refused,
            default => throw new ToolCallException('response must be "accepted", "disputed" or "refused".'),
        };

        $reasonCode = null;

        if ($reason !== null) {
            $reasonCode = ResponseReason::tryFrom($reason) ?? throw new ToolCallException(sprintf(
                'Unknown reason "%s". Valid codes: %s.',
                $reason,
                implode(', ', array_map(static fn (ResponseReason $case): string => $case->value, ResponseReason::cases())),
            ));
        }

        if (! $this->receiptManager->canRespond($receipt)) {
            throw new ToolCallException('This invoice cannot be answered: it has a final answer already, or no platform account can send one.');
        }

        try {
            $this->receiptManager->respond($receipt, $answer, $reasonCode, $comment);
        } catch (RuntimeException $exception) {
            throw new ToolCallException($this->translator->trans($exception->getMessage(), [], null, 'en'), 0, $exception);
        }

        return $this->receipt($receipt);
    }

    /**
     * @return array<string, mixed>
     */
    private function receipt(ElectronicInvoiceReceipt $receipt): array
    {
        $bill = $this->billRepository->findOneBy(['electronicInvoiceReceipt' => $receipt]);

        return [
            'id' => $receipt->getId()?->toRfc4122(),
            'invoice_number' => $receipt->getInvoiceNumber(),
            'seller_name' => $receipt->getSellerName(),
            'seller_identifier' => $receipt->getSellerIdentifier(),
            'issue_date' => $receipt->getIssueDate()?->format('Y-m-d'),
            'currency' => $receipt->getCurrencyCode(),
            'total_amount' => $receipt->getTotalAmount()?->__toString(),
            'tax_amount' => $receipt->getTaxAmount()?->__toString(),
            'supply_type' => $receipt->getSupplyType()?->value,
            'response' => match ($receipt->getResponse()) {
                ReceiptResponse::Accepted => 'accepted',
                ReceiptResponse::Disputed => 'disputed',
                ReceiptResponse::Refused => 'refused',
                null => null,
            },
            'response_reason' => $receipt->getResponseReason()?->value,
            'responded_at' => $receipt->getRespondedAt()?->format(DateTimeImmutable::ATOM),
            'bill_id' => $bill?->getId()?->toRfc4122(),
        ];
    }

    private function supplier(?string $supplierId, ?string $supplierName): Client
    {
        if ($supplierId !== null) {
            $supplier = $this->clientRepository->find(UlidParser::parse($supplierId, 'supplier_id'));

            if (! $supplier instanceof Client) {
                throw new ToolCallException(sprintf('Supplier %s not found.', $supplierId));
            }

            return $supplier;
        }

        if ($supplierName === null || trim($supplierName) === '') {
            throw new ToolCallException('Give a supplier_id, or a supplier_name.');
        }

        // A business's name is its own, archived records included.
        $existing = $this->clientRepository->findOneByNameIncludingArchived(trim($supplierName));

        if ($existing instanceof Client) {
            return $existing->isArchived() === true
                ? throw new ToolCallException(sprintf('The record of "%s" is archived: it has to be restored in Augias first.', $existing->getName()))
                : $existing;
        }

        return new Client()
            ->setName(trim($supplierName))
            ->setIsClient(false)
            ->setIsSupplier(true);
    }

    private function category(?string $categoryId): ?Category
    {
        if ($categoryId === null || $categoryId === '') {
            return null;
        }

        $category = $this->categoryRepository->find(UlidParser::parse($categoryId, 'category_id'));

        if (! $category instanceof Category || ! \in_array($category, $this->categoryRepository->sortedForUsage(CategoryUsage::Purchase), true)) {
            throw new ToolCallException(sprintf('Purchase category %s not found.', $categoryId));
        }

        return $category;
    }

    private function bill(string $billId): Bill
    {
        $bill = $this->billRepository->find(UlidParser::parse($billId, 'bill_id'));

        if (! $bill instanceof Bill) {
            throw new ToolCallException(sprintf('Purchase %s not found.', $billId));
        }

        return $bill;
    }

    private function findReceipt(string $receiptId): ElectronicInvoiceReceipt
    {
        $receipt = $this->receiptRepository->find(UlidParser::parse($receiptId, 'received_invoice_id'));

        if (! $receipt instanceof ElectronicInvoiceReceipt) {
            throw new ToolCallException(sprintf('Received invoice %s not found.', $receiptId));
        }

        return $receipt;
    }

    private function amount(int | string | null $value, string $field): ?BigInteger
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return BigInteger::of($value);
        } catch (MathException) {
            throw new ToolCallException(sprintf('%s must be a whole number in the minor unit (e.g. cents).', $field));
        }
    }

    private function date(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            throw new ToolCallException(sprintf('Invalid date "%s". Use ISO-8601 format (YYYY-MM-DD).', $value));
        }
    }
}
