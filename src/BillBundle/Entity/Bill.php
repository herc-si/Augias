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

namespace Augias\BillBundle\Entity;

use Augias\BillBundle\Enum\BillCreditKind;
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Repository\BillRepository;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Doctrine\Type\BigIntegerType;
use Augias\CoreBundle\Entity\Category;
use Augias\CoreBundle\Enum\RecordKind;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\CoreBundle\Journal\Journalled;
use Augias\CoreBundle\Traits\Entity\CompanyAware;
use Augias\CoreBundle\Traits\Entity\TimeStampable;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Brick\Math\BigNumber;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Money\Currency;
use Money\Money;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * An invoice this company received from a supplier (a {@see Client} flagged
 * {@see Client::isSupplier()}) and owes money on — the accounts-payable
 * mirror of {@see \Augias\InvoiceBundle\Entity\Invoice}.
 * Either typed in directly (starts {@see BillStatus::Draft}) or created from
 * an already-received {@see ElectronicInvoiceReceipt} (starts
 * {@see BillStatus::Pending} directly, via {@see \Augias\BillBundle\Manager\BillManager::createFromReceipt()}).
 *
 * @see \Augias\BillBundle\Tests\Entity\BillTest
 */
#[ORM\Table(name: Bill::TABLE_NAME)]
#[ORM\Entity(repositoryClass: BillRepository::class)]
class Bill implements Journalled
{
    final public const string TABLE_NAME = 'bills';

    use CompanyAware;
    use TimeStampable;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[ORM\ManyToOne(targetEntity: Client::class)]
    #[ORM\JoinColumn(name: 'supplier_id', nullable: false, onDelete: 'CASCADE')]
    private Client $supplier;

    /**
     * The supplier's own invoice number — distinct from this record's own id,
     * kept as free text since we don't control its format.
     */
    #[ORM\Column(name: 'bill_number', type: Types::STRING, length: 125, nullable: true)]
    private ?string $billNumber = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 20, enumType: BillStatus::class)]
    private BillStatus $status = BillStatus::Draft;

    /**
     * A purchase to pay, or a credit note from the supplier taking some of one
     * back ({@see BillKind}).
     */
    #[ORM\Column(name: 'kind', type: Types::STRING, length: 20, enumType: BillKind::class, options: ['default' => 'invoice'])]
    private BillKind $kind = BillKind::Invoice;

    /**
     * For a credit note, the purchase it corrects — found by the supplier's
     * invoice number it names (BT-25) when it came electronically. Null when
     * it names none, or one not recorded here: it is then the supplier's
     * credit, to set against any of their purchases.
     */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'credited_bill_id', nullable: true, onDelete: 'SET NULL')]
    private ?self $creditedBill = null;

    #[ORM\Column(name: 'issue_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $issueDate = null;

    /**
     * The day the bill reached the company: the day it was typed in, imported,
     * or fetched from the e-invoicing platform. The purchase list is sorted on
     * it. Nullable in the table only so the column could be added to existing
     * rows; every new bill gets one in the constructor.
     */
    #[ORM\Column(name: 'received_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $receivedDate = null;

    #[ORM\Column(name: 'due_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $dueDate = null;

    #[ORM\Column(name: 'total_amount', type: BigIntegerType::NAME)]
    private BigNumber $totalAmount;

    /**
     * The VAT the supplier charged, as their document states it.
     *
     * Typed in rather than worked out: a supplier's bill is a document that
     * arrives, not a total the application computed, and its tax is whatever is
     * printed on it — several rates, rounding of their own, a partial
     * exemption. Asking for the figure is both simpler and truer than deriving
     * it from a rate.
     *
     * Null when tax does not apply, which is not the same as a bill that bore
     * none: a company outside the scope of VAT deducts nothing either way, and
     * a zero here would claim the supplier charged none.
     *
     * One figure, not a breakdown by rate, because that is how deductible VAT
     * is declared — a single box, unlike the tax collected on sales.
     */
    #[ORM\Column(name: 'tax_amount', type: BigIntegerType::NAME, nullable: true)]
    private ?BigNumber $taxAmount = null;

    /**
     * What was bought — which, with {@see $supplierVatOnDebits}, decides when
     * the VAT on it may be deducted: when it falls due at the supplier (CGI
     * art. 271, I-2). Services by default, as every bill was taken to be.
     */
    #[ORM\Column(name: 'supply_type', type: Types::STRING, length: 10, enumType: SupplyType::class, options: ['default' => 'services'])]
    private SupplyType $supplyType = SupplyType::Services;

    /**
     * Whether the supplier opted for VAT on debits, which their bill has to
     * say ("Option pour le paiement de la taxe d'après les débits"). Their
     * VAT on services then falls due when they invoice, and is deductible
     * then rather than when it is paid.
     */
    #[ORM\Column(name: 'supplier_vat_on_debits', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $supplierVatOnDebits = false;

    /**
     * Said of a purchase from Stripe only: it is for the fees Stripe kept on the
     * payments, which the reports count already. Unticked for another
     * service of theirs, a cost of its own.
     */
    #[ORM\Column(name: 'stripe_fees', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $stripeFees = true;

    /**
     * The French rate of the VAT the company accounts for itself on a
     * purchase from a business abroad that charged none (reverse charge,
     * CGI art. 283-1 and 283-2; intra-Community acquisitions, art. 256 bis).
     * A percentage, "20". Null reads as the standard rate.
     */
    #[ORM\Column(name: 'reverse_charge_rate', type: Types::STRING, length: 8, nullable: true)]
    private ?string $reverseChargeRate = null;

    #[ORM\Column(name: 'currency_code', type: Types::STRING, length: 3)]
    private string $currencyCode;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(name: 'category_id', nullable: true, onDelete: 'SET NULL')]
    private ?Category $category = null;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    /**
     * Provenance only — set when this bill was created from an imported
     * electronic invoice. Never required: a bill can be entered by hand with
     * no receipt behind it at all.
     */
    #[ORM\ManyToOne(targetEntity: ElectronicInvoiceReceipt::class)]
    #[ORM\JoinColumn(name: 'electronic_invoice_receipt_id', nullable: true, onDelete: 'SET NULL')]
    private ?ElectronicInvoiceReceipt $electronicInvoiceReceipt = null;

    /**
     * Relative path from the project root to a manually-uploaded document,
     * following the same `var/`-relative-path + Filesystem convention as
     * {@see \Augias\CoreBundle\Entity\ExportJob::$archivePath}. Null
     * when the bill instead points at a receipt's own document, or has none.
     */
    #[ORM\Column(name: 'document_path', type: Types::STRING, length: 512, nullable: true)]
    private ?string $documentPath = null;

    #[ORM\Column(name: 'document_mime_type', type: Types::STRING, length: 100, nullable: true)]
    private ?string $documentMimeType = null;

    /**
     * @var Collection<int, BillPayment>
     */
    #[ORM\OneToMany(targetEntity: BillPayment::class, mappedBy: 'bill', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['paidDate' => 'DESC'])]
    private Collection $payments;

    /**
     * For a credit note: how it was used — set against purchases, paid back.
     *
     * @var Collection<int, BillCreditAllocation>
     */
    #[ORM\OneToMany(targetEntity: BillCreditAllocation::class, mappedBy: 'creditNote')]
    #[ORM\OrderBy(['allocatedOn' => 'ASC'])]
    private Collection $creditUses;

    /**
     * For a purchase: the credit notes set against it.
     *
     * @var Collection<int, BillCreditAllocation>
     */
    #[ORM\OneToMany(targetEntity: BillCreditAllocation::class, mappedBy: 'bill')]
    #[ORM\OrderBy(['allocatedOn' => 'ASC'])]
    private Collection $creditOffsets;

    public function __construct()
    {
        $this->payments = new ArrayCollection();
        $this->creditUses = new ArrayCollection();
        $this->creditOffsets = new ArrayCollection();
        $this->receivedDate = new DateTimeImmutable('today');
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function getSupplier(): Client
    {
        return $this->supplier;
    }

    public function setSupplier(Client $supplier): self
    {
        $this->supplier = $supplier;

        return $this;
    }

    /**
     * Whether a supplier has been set yet — a plain `getSupplier()` call
     * throws on a brand new, not-yet-persisted Bill since the property is
     * required and has no default, which `BillType` needs to check safely
     * (the `supplier` field is unmapped, so it fills its own default from
     * the entity rather than relying on the form's automatic mapping).
     */
    public function hasSupplier(): bool
    {
        return isset($this->supplier);
    }

    public function getBillNumber(): ?string
    {
        return $this->billNumber;
    }

    public function setBillNumber(?string $billNumber): self
    {
        $this->billNumber = $billNumber;

        return $this;
    }

    public function getStatus(): BillStatus
    {
        return $this->status;
    }

    public function setStatus(BillStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getStatusValue(): string
    {
        return $this->status->value;
    }

    public function setStatusValue(string $status): self
    {
        $this->status = BillStatus::from($status);

        return $this;
    }

    public function getIssueDate(): ?DateTimeImmutable
    {
        return $this->issueDate;
    }

    public function setIssueDate(?DateTimeImmutable $issueDate): self
    {
        $this->issueDate = $issueDate;

        return $this;
    }

    public function getReceivedDate(): ?DateTimeImmutable
    {
        return $this->receivedDate;
    }

    public function setReceivedDate(?DateTimeImmutable $receivedDate): self
    {
        $this->receivedDate = $receivedDate;

        return $this;
    }

    public function getDueDate(): ?DateTimeImmutable
    {
        return $this->dueDate;
    }

    public function setDueDate(?DateTimeImmutable $dueDate): self
    {
        $this->dueDate = $dueDate;

        return $this;
    }

    public function getTotalAmount(): BigNumber
    {
        return $this->totalAmount;
    }

    public function setTotalAmount(BigNumber $totalAmount): self
    {
        $this->totalAmount = $totalAmount;

        return $this;
    }

    public function getTaxAmount(): ?BigNumber
    {
        return $this->taxAmount;
    }

    public function setTaxAmount(?BigNumber $taxAmount): self
    {
        $this->taxAmount = $taxAmount;

        return $this;
    }

    public function getSupplyType(): SupplyType
    {
        return $this->supplyType;
    }

    public function setSupplyType(SupplyType $supplyType): self
    {
        $this->supplyType = $supplyType;

        return $this;
    }

    public function isStripeFees(): bool
    {
        return $this->stripeFees;
    }

    public function setStripeFees(bool $stripeFees): self
    {
        $this->stripeFees = $stripeFees;

        return $this;
    }

    public function isSupplierVatOnDebits(): bool
    {
        return $this->supplierVatOnDebits;
    }

    public function setSupplierVatOnDebits(bool $supplierVatOnDebits): self
    {
        $this->supplierVatOnDebits = $supplierVatOnDebits;

        return $this;
    }

    /**
     * Whether the VAT on this bill may be deducted on its date rather than
     * when it is paid: goods, whose VAT falls due at the supplier on delivery,
     * or services from a supplier who opted for debits. Otherwise it falls due
     * at the supplier when they are paid, and is deductible then.
     */
    public function isTaxDeductibleOnIssue(): bool
    {
        return $this->supplyType->isTaxedOnIssue() || $this->supplierVatOnDebits;
    }

    /**
     * What the bill came to before the supplier's tax — the whole of it when no
     * tax was recorded.
     */
    public function getNetAmount(): BigNumber
    {
        return $this->taxAmount instanceof BigNumber
            ? $this->totalAmount->toBigInteger()->minus($this->taxAmount)
            : $this->totalAmount;
    }

    public function getReverseChargeRate(): ?string
    {
        return $this->reverseChargeRate;
    }

    public function setReverseChargeRate(?string $reverseChargeRate): self
    {
        $this->reverseChargeRate = $reverseChargeRate;

        return $this;
    }

    public function getCurrencyCode(): string
    {
        return $this->currencyCode;
    }

    public function setCurrencyCode(string $currencyCode): self
    {
        $this->currencyCode = $currencyCode;

        return $this;
    }

    public function getTotal(): Money
    {
        return new Money((string) $this->totalAmount, new Currency($this->currencyCode));
    }

    /**
     * The sum of every recorded {@see BillPayment} against this bill.
     */
    public function getPaidAmount(): BigNumber
    {
        $total = BigNumber::of(0);

        foreach ($this->payments as $payment) {
            $total = $total->plus($payment->getAmount());
        }

        return $total;
    }

    /**
     * For a purchase, what is still owed: its total less what was paid and
     * the credit notes set against it. For a credit note, what is left of it
     * to use. Never negative.
     */
    public function getBalance(): Money
    {
        $used = $this->isCreditNote()
            ? $this->getCreditUsedAmount()->toBigDecimal()
            : $this->getPaidAmount()->toBigDecimal()->plus($this->getCreditOffsetAmount()->toBigDecimal());

        $balance = $this->totalAmount->toBigDecimal()->minus($used);

        if ($balance->isNegative()) {
            $balance = $balance->multipliedBy(0);
        }

        return new Money((string) $balance, new Currency($this->currencyCode));
    }

    /**
     * For a purchase, the credit notes set against it.
     */
    public function getCreditOffsetAmount(): BigNumber
    {
        $total = BigNumber::of(0);

        foreach ($this->creditOffsets as $offset) {
            $total = $total->plus($offset->getAmount());
        }

        return $total;
    }

    /**
     * For a credit note, what was set against purchases or paid back.
     */
    public function getCreditUsedAmount(): BigNumber
    {
        $total = BigNumber::of(0);

        foreach ($this->creditUses as $use) {
            $total = $total->plus($use->getAmount());
        }

        return $total;
    }

    public function getKind(): BillKind
    {
        return $this->kind;
    }

    public function setKind(BillKind $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function isCreditNote(): bool
    {
        return BillKind::CreditNote === $this->kind;
    }

    public function getCreditedBill(): ?self
    {
        return $this->creditedBill;
    }

    public function setCreditedBill(?self $creditedBill): self
    {
        $this->creditedBill = $creditedBill;

        return $this;
    }

    /**
     * @return Collection<int, BillCreditAllocation>
     */
    public function getCreditUses(): Collection
    {
        return $this->creditUses;
    }

    /**
     * @return Collection<int, BillCreditAllocation>
     */
    public function getCreditOffsets(): Collection
    {
        return $this->creditOffsets;
    }

    /**
     * Records a use of this credit note on both sides at once, so that both
     * balances are right before anything is flushed.
     */
    public function addCreditUse(BillCreditAllocation $allocation): self
    {
        if (! $this->creditUses->contains($allocation)) {
            $this->creditUses->add($allocation);
            $allocation->setCreditNote($this);
        }

        $target = $allocation->getBill();

        if (BillCreditKind::Offset === $allocation->getKind() && $target instanceof self && ! $target->creditOffsets->contains($allocation)) {
            $target->creditOffsets->add($allocation);
        }

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }

    public function getElectronicInvoiceReceipt(): ?ElectronicInvoiceReceipt
    {
        return $this->electronicInvoiceReceipt;
    }

    public function setElectronicInvoiceReceipt(?ElectronicInvoiceReceipt $electronicInvoiceReceipt): self
    {
        $this->electronicInvoiceReceipt = $electronicInvoiceReceipt;

        return $this;
    }

    public function getDocumentPath(): ?string
    {
        return $this->documentPath;
    }

    public function setDocumentPath(?string $documentPath): self
    {
        $this->documentPath = $documentPath;

        return $this;
    }

    public function getDocumentMimeType(): ?string
    {
        return $this->documentMimeType;
    }

    public function setDocumentMimeType(?string $documentMimeType): self
    {
        $this->documentMimeType = $documentMimeType;

        return $this;
    }

    /**
     * Received through the platform with its file, a bill has its document:
     * the supplier's original is not to be replaced.
     */
    public function acceptsDocument(): bool
    {
        return $this->electronicInvoiceReceipt?->hasDocument() !== true;
    }

    public function hasDocument(): bool
    {
        return $this->documentPath !== null || $this->electronicInvoiceReceipt?->hasDocument() === true;
    }

    /**
     * @return Collection<int, BillPayment>
     */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    public function addPayment(BillPayment $payment): self
    {
        if (! $this->payments->contains($payment)) {
            $this->payments->add($payment);
            $payment->setBill($this);
        }

        return $this;
    }

    public function journalKind(): RecordKind
    {
        return RecordKind::Bill;
    }

    public function journalLabel(): string
    {
        return (string) $this->getBillNumber();
    }
}
