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

namespace Augias\InvoiceBundle\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\NumericFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use Augias\ApiBundle\State\Processor\InvoiceTransitionProcessor;
use Augias\ApiBundle\State\Provider\InvoiceTransitionProvider;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\CoreBundle\Doctrine\Type\BigIntegerType;
use Augias\CoreBundle\Entity\LineInterface;
use Augias\CoreBundle\Enum\RecordKind;
use Augias\CoreBundle\Journal\Journalled;
use Augias\CoreBundle\Traits\Entity\Archivable;
use Augias\CoreBundle\Traits\Entity\TimeStampable;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\InvoiceBundle\Traits\InvoiceStatusTrait;
use Augias\InvoiceBundle\Validator\Constraints\WithinPlanInvoiceLimit;
use Augias\PaymentBundle\Entity\Payment;
use Augias\QuoteBundle\Entity\Quote;
use Augias\TaxBundle\Entity\InvoiceTax;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Stringable;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use function array_filter;
use function array_values;
use function trim;

#[ORM\Table(name: Invoice::TABLE_NAME)]
#[ORM\UniqueConstraint(name: Invoice::NUMBER_INDEX, columns: ['company_id', 'invoice_id'])]
#[ORM\Index(columns: ['quote_id'])]
#[ORM\Index(name: 'idx_invoice_reminder_scan', columns: ['due', 'status'])]
#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
#[ApiFilter(SearchFilter::class, properties: ['status' => 'exact', 'client' => 'exact'])]
#[ApiFilter(DateFilter::class, properties: ['invoiceDate', 'due', 'paidDate'])]
#[ApiFilter(OrderFilter::class, properties: ['invoiceDate', 'due', 'status'])]
#[ApiFilter(NumericFilter::class, properties: ['balance'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(),
        new Patch(),
        new Delete(),
        new GetCollection(
            uriTemplate: '/clients/{clientId}/invoices',
            uriVariables: [
                'clientId' => new Link(
                    fromProperty: 'invoices',
                    fromClass: Client::class,
                ),
            ],
        ),
        new Post(
            uriTemplate: '/invoices/{id}/transitions/{transition}',
            uriVariables: [
                'id' => new Link(fromClass: Invoice::class),
            ],
            input: false,
            output: Invoice::class,
            name: 'invoice_transition',
            provider: InvoiceTransitionProvider::class,
            processor: InvoiceTransitionProcessor::class,
        ),
    ],
    normalizationContext: [
        'groups' => ['invoice_api:read'],
        AbstractObjectNormalizer::SKIP_NULL_VALUES => false,
    ],
    denormalizationContext: [
        'groups' => ['invoice_api:write'],
        AbstractObjectNormalizer::SKIP_NULL_VALUES => false,
    ],
)]
#[ORM\AssociationOverrides([new ORM\AssociationOverride(name: 'company', inversedBy: 'invoices')])]
#[WithinPlanInvoiceLimit]
class Invoice extends BaseInvoice implements Stringable, Journalled
{
    final public const string TABLE_NAME = 'invoices';

    /**
     * One number per invoice in a company. A draft has none (NULL), which a
     * unique index lets any number of rows share.
     */
    final public const string NUMBER_INDEX = 'invoice_number_unique';

    use Archivable;
    use InvoiceStatusTrait {
        Archivable::isArchived insteadof InvoiceStatusTrait;
    }
    use TimeStampable;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 25, enumType: InvoiceStatus::class)]
    #[Groups(['invoice_api:read', 'searchable'])]
    #[ApiProperty(writable: false)]
    protected ?InvoiceStatus $status = null;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    #[Groups(['invoice_api:read', 'searchable'])]
    private ?Ulid $id = null;

    /**
     * The invoice's number, taken when it is finalised, not before: a draft
     * that took one and was then dropped left a gap in the series, or used a
     * number older than invoices issued meanwhile (08/10/2026). Null while a
     * draft.
     */
    #[ORM\Column(name: 'invoice_id', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['invoice_api:read', 'invoice_api:write', 'searchable'])]
    private ?string $invoiceId = null;

    #[ORM\Column(name: 'uuid', type: Types::STRING, length: 36)]
    #[Groups(['invoice_api:read'])]
    #[ApiProperty(writable: false)]
    private ?string $uuid = null;

    #[ApiProperty(
        example: '/api/clients/3fa85f64-5717-4562-b3fc-2c963f66afa6',
        iris: ['https://schema.org/Organization']
    )]
    #[ORM\ManyToOne(targetEntity: Client::class, cascade: ['persist'], inversedBy: 'invoices')]
    #[ORM\JoinColumn(name: 'client_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotBlank]
    #[Groups(['invoice_api:read', 'invoice_api:write', 'searchable'])]
    private ?Client $client = null;

    #[ORM\Column(name: 'balance_amount', type: BigIntegerType::NAME)]
    #[Groups(['invoice_api:read'])]
    #[ApiProperty(
        writable: false,
        openapiContext: [
            'type' => 'number',
        ],
        jsonSchemaContext: [
            'type' => 'number',
        ]
    )]
    private BigNumber $balance;

    #[ORM\Column(name: 'due', type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\Type(type: DateTimeInterface::class)]
    #[Groups(['invoice_api:read', 'invoice_api:write'])]
    private ?DateTimeInterface $due = null;

    #[ORM\Column(name: 'invoice_date', type: Types::DATE_IMMUTABLE, nullable: false)]
    #[Assert\Type(type: DateTimeInterface::class)]
    #[Groups(['invoice_api:read', 'invoice_api:write'])]
    private DateTimeInterface $invoiceDate;

    /**
     * When the goods were delivered or the service carried out, when that is
     * not the invoice date.
     *
     * The law asks for it on the invoice in that case (CGI ann. II, art. 242
     * nonies A, I-7°), and it is the day the VAT on goods falls due (CGI art.
     * 269, 2-a) — unless a deposit came first. Empty means the invoice date,
     * which is what it was taken to be before it could be told apart.
     */
    #[ORM\Column(name: 'delivery_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\Type(type: DateTimeInterface::class)]
    #[Groups(['invoice_api:read', 'invoice_api:write'])]
    private ?DateTimeImmutable $deliveryDate = null;

    #[ORM\Column(name: 'paid_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Assert\Type(type: DateTimeInterface::class)]
    #[Groups(['invoice_api:read', 'invoice_api:write'])]
    private ?DateTimeInterface $paidDate = null;

    /**
     * @var Collection<int, Payment>
     */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'invoice', cascade: ['persist'], orphanRemoval: true)]
    #[Groups(['invoice_api:read', 'invoice_api:write'])]
    #[ApiProperty(example: ['/api/payments/3fa85f64-5717-4562-b3fc-2c963f66afa6'])]
    private Collection $payments;

    #[ORM\OneToOne(targetEntity: Quote::class, inversedBy: 'invoice')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['invoice_api:read'])]
    #[ApiProperty(example: '/api/quotes/3fa85f64-5717-4562-b3fc-2c963f66afa6')]
    private ?Quote $quote = null;

    /**
     * The quote this invoice bills a deposit on, when it is a deposit invoice.
     *
     * A link of its own, beside {@see $quote}: that one stays "the invoice of
     * the quote", one to one — the final invoice — while a quote can have
     * several deposits billed before it.
     */
    #[ORM\ManyToOne(targetEntity: Quote::class, inversedBy: 'depositInvoices')]
    #[ORM\JoinColumn(name: 'deposit_quote_id', nullable: true, onDelete: 'SET NULL')]
    private ?Quote $depositForQuote = null;

    #[ORM\ManyToOne(targetEntity: RecurringInvoice::class, inversedBy: 'invoices')]
    #[ORM\JoinColumn(name: 'recurring_invoice_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?RecurringInvoice $recurringInvoice = null;

    /**
     * @var Collection<int, Line>
     */
    #[ORM\OneToMany(targetEntity: Line::class, mappedBy: 'invoice', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    #[Assert\Valid]
    #[Assert\Count(min: 1, minMessage: 'invoice.lines.min')]
    #[Groups(['invoice_api:read', 'invoice_api:write'])]
    private Collection $lines;

    /**
     * @var Collection<int, Contact>
     */
    #[ApiProperty(
        writableLink: true,
        example: ['/api/clients/3fa85f64-5717-4562-b3fc-2c963f66afa6/contact/3fa85f64-5717-4562-b3fc-2c963f66afa6'],
    )]
    #[ORM\ManyToMany(targetEntity: Contact::class, inversedBy: 'invoices')]
    #[ORM\JoinTable(name: 'invoice_contact')]
    #[Assert\Count(min: 1, minMessage: 'invoice.users.min')]
    #[Groups(['invoice_api:read', 'invoice_api:write'])]
    private Collection $users;

    /**
     * @var Collection<int, InvoiceTax>
     */
    #[ORM\OneToMany(targetEntity: InvoiceTax::class, mappedBy: 'invoice', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups(['invoice_api:read', 'invoice_api:write'])]
    private Collection $invoiceTaxes;

    /**
     * @var Collection<int, ElectronicInvoiceSubmission>
     */
    #[ORM\OneToMany(targetEntity: ElectronicInvoiceSubmission::class, mappedBy: 'invoice', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['created' => 'DESC'])]
    private Collection $electronicInvoiceSubmissions;

    /**
     * Corrections raised against this invoice. An invoice may be credited
     * more than once — a partial return today, a rebate next quarter.
     *
     * @var Collection<int, CreditNote>
     */
    #[ORM\OneToMany(targetEntity: CreditNote::class, mappedBy: 'creditedInvoice')]
    #[ORM\OrderBy(['created' => 'DESC'])]
    private Collection $creditNotes;

    /**
     * Credit notes set against this invoice. Not the same thing as the credit
     * notes raised *about* it — a rebate raised on nothing in particular can
     * still be used to settle this one.
     *
     * @var Collection<int, CreditNoteAllocation>
     */
    #[ORM\OneToMany(targetEntity: CreditNoteAllocation::class, mappedBy: 'invoice')]
    private Collection $creditNoteAllocations;

    public function __construct()
    {
        parent::__construct();

        $this->payments = new ArrayCollection();
        $this->lines = new ArrayCollection();
        $this->users = new ArrayCollection();
        $this->invoiceTaxes = new ArrayCollection();
        $this->electronicInvoiceSubmissions = new ArrayCollection();
        $this->creditNotes = new ArrayCollection();
        $this->creditNoteAllocations = new ArrayCollection();
        $this->balance = BigInteger::zero();
        $this->invoiceDate = CarbonImmutable::now();
        $this->setUuid(Uuid::v7());
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    /**
     * @return Collection<int, CreditNote>
     */
    public function getCreditNotes(): Collection
    {
        return $this->creditNotes;
    }

    /**
     * @return Collection<int, CreditNoteAllocation>
     */
    public function getCreditNoteAllocations(): Collection
    {
        return $this->creditNoteAllocations;
    }

    public function getStatus(): ?InvoiceStatus
    {
        return $this->status;
    }

    public function setStatus(InvoiceStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getStatusValue(): ?string
    {
        return $this->status?->value;
    }

    public function setStatusValue(string $status): static
    {
        $this->status = InvoiceStatus::from($status);

        return $this;
    }

    public function getUuid(): Uuid
    {
        return Uuid::fromString($this->uuid);
    }

    public function setUuid(Uuid $uuid): self
    {
        $this->uuid = $uuid->toString();
        return $this;
    }

    public function getClient(): ?Client
    {
        return $this->client;
    }

    public function setClient(?Client $client): self
    {
        $this->client = $client;

        return $this;
    }

    public function getBalance(): BigNumber
    {
        return $this->balance;
    }

    /**
     * @throws MathException
     */
    public function setBalance(BigNumber | float | int | string $balance): self
    {
        $this->balance = BigNumber::of($balance);

        return $this;
    }

    public function getDue(): ?DateTimeInterface
    {
        return $this->due;
    }

    public function setDue(?DateTimeInterface $due): self
    {
        $this->due = $due;
        return $this;
    }

    public function getPaidDate(): ?DateTimeInterface
    {
        return $this->paidDate;
    }

    public function setPaidDate(?DateTimeImmutable $paidDate): self
    {
        $this->paidDate = $paidDate;
        return $this;
    }

    public function addLine(LineInterface $line): self
    {
        assert($line instanceof Line);
        $this->lines->add($line);
        $line->setInvoice($this);
        if (isset($this->company)) {
            $line->setCompany($this->getCompany());
        }

        return $this;
    }

    public function removeLine(Line $line): self
    {
        $this->lines->removeElement($line);
        $line->setInvoice(null);
        return $this;
    }

    /**
     * Whether every disbursement on the invoice has the supplier's document
     * behind it. False when there is none to justify.
     */
    public function hasAllDisbursementReceipts(): bool
    {
        $any = false;

        foreach ($this->lines as $line) {
            if (! $line->isDisbursement()) {
                continue;
            }

            if ($line->lacksReceipt()) {
                return false;
            }

            $any = true;
        }

        return $any;
    }

    /*
     * The invoice as a document, and the disbursement note beside it.
     *
     * Disbursements are entered on the invoice — one operation, one entry —
     * but they go out on a note of their own. EN 16931 forbids a "not subject
     * to VAT" breakdown next to any other (BR-O-11), so an e-invoice cannot
     * carry fees and disbursements together; and a disbursement note is not
     * an invoice, so it stays outside e-invoicing altogether. What the client
     * owes is still the whole, and the payments and balance above stay
     * figures of the whole. The methods below split them for the two
     * documents, the disbursements taking their share of the balance pro rata,
     * as the books do (see LedgerFeeder).
     */

    /**
     * The lines the invoice document shows: everything but the disbursements.
     *
     * @return list<Line>
     */
    public function getFeeLines(): array
    {
        return array_values($this->lines->filter(static fn (Line $line): bool => ! $line->isDisbursement())->toArray());
    }

    /**
     * The lines the disbursement note shows.
     *
     * @return list<Line>
     */
    public function getDisbursementLines(): array
    {
        return array_values($this->lines->filter(static fn (Line $line): bool => $line->isDisbursement())->toArray());
    }

    /**
     * An invoice entered with nothing but disbursements has no invoice to
     * issue — only the note.
     */
    public function hasOnlyDisbursements(): bool
    {
        return ! $this->lines->isEmpty() && [] === $this->getFeeLines();
    }

    /**
     * @throws MathException
     */
    public function getFeesTotal(): BigNumber
    {
        return $this->getTotal()->toBigDecimal()->minus($this->getDisbursementTotal());
    }

    /**
     * What the invoice document asks for once withholding is off. Withholding
     * is computed on the fees alone, the disbursements being outside the
     * document's subtotal.
     *
     * @throws MathException
     */
    public function getFeesPayableAmount(): BigNumber
    {
        $payable = $this->getPayableAmount();

        if ($payable->isZero()) {
            $payable = $this->getTotal()->toBigDecimal()->minus($this->getWithholdingAmount());
        }

        return $payable->toBigDecimal()->minus($this->getDisbursementTotal());
    }

    /**
     * The disbursements' share of what is still owed, pro rata of the total.
     *
     * @throws MathException
     */
    public function getDisbursementBalance(): BigNumber
    {
        $disbursements = $this->getDisbursementTotal()->toBigDecimal();
        $total = $this->getTotal()->toBigDecimal();
        $balance = $this->getBalance()->toBigDecimal();

        if (! $disbursements->isPositive() || ! $total->isPositive() || ! $balance->isPositive()) {
            return BigInteger::zero();
        }

        if ($balance->isGreaterThanOrEqualTo($total)) {
            return $disbursements->toScale(0, RoundingMode::HalfEven)->toBigInteger();
        }

        return $disbursements
            ->multipliedBy($balance)
            ->dividedBy($total, 0, RoundingMode::HalfEven)
            ->toBigInteger();
    }

    /**
     * @throws MathException
     */
    public function getFeesBalance(): BigNumber
    {
        return $this->getBalance()->toBigDecimal()->minus($this->getDisbursementBalance());
    }

    /**
     * What is left for the client to transfer. The balance counts the tax
     * the client withholds and pays to the State in the seller's place: that
     * part never reaches the seller.
     *
     * @throws MathException
     */
    public function getTransferAmount(): BigNumber
    {
        return $this->getBalance()->toBigDecimal()->minus($this->getWithholdingAmount());
    }

    /**
     * The same for the fees alone, which is what the invoice document asks
     * for: the disbursements are paid on their own note.
     *
     * @throws MathException
     */
    public function getFeesTransferAmount(): BigNumber
    {
        return $this->getFeesBalance()->toBigDecimal()->minus($this->getWithholdingAmount());
    }

    /**
     * What has been paid towards the fees — the one figure the invoice
     * document can show for payments that each covered fees and
     * disbursements alike.
     *
     * @throws MathException
     */
    public function getFeesPaid(): BigNumber
    {
        return $this->getFeesTotal()->toBigDecimal()->minus($this->getFeesBalance());
    }

    /**
     * @throws MathException
     */
    public function getDisbursementPaid(): BigNumber
    {
        return $this->getDisbursementTotal()->toBigDecimal()->minus($this->getDisbursementBalance());
    }

    /**
     * The note's reference: the invoice's own number, so that the two are
     * read together. A disbursement note is not an invoice and owes nothing
     * to the invoice sequence.
     */
    public function getDisbursementNoteId(): string
    {
        return 'ND-' . $this->getInvoiceId();
    }

    /**
     * @return Collection<int, Line>
     */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    #[ORM\PrePersist]
    public function updateLines(): void
    {
        foreach ($this->lines as $line) {
            $line->setInvoice($this);
        }
    }

    public function addPayment(Payment $payment): self
    {
        $this->payments->add($payment);
        $payment->setInvoice($this);
        return $this;
    }

    public function removePayment(Payment $payment): self
    {
        $this->payments->removeElement($payment);
        return $this;
    }

    /**
     * @return Collection<int, Payment>
     */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    /**
     * @return Collection<int, ElectronicInvoiceSubmission>
     */
    public function getElectronicInvoiceSubmissions(): Collection
    {
        return $this->electronicInvoiceSubmissions;
    }

    public function getQuote(): ?Quote
    {
        return $this->quote;
    }

    public function setQuote(Quote $quote): self
    {
        $this->quote = $quote;
        $quote->setInvoice($this);
        return $this;
    }

    public function getDepositForQuote(): ?Quote
    {
        return $this->depositForQuote;
    }

    public function setDepositForQuote(?Quote $quote): self
    {
        $this->depositForQuote = $quote;

        if ($quote instanceof Quote && ! $quote->getDepositInvoices()->contains($this)) {
            $quote->getDepositInvoices()->add($this);
        }

        return $this;
    }

    /**
     * A deposit invoice bills part of a quote ahead of the work.
     */
    public function isDeposit(): bool
    {
        return $this->depositForQuote instanceof Quote;
    }

    /**
     * Lets go of the quote the invoice came from, which is being deleted. The
     * invoice stays whatever happens to the quote: it is the document that
     * counts, and the link is only where it came from.
     */
    public function detachQuote(): self
    {
        $this->quote = null;

        return $this;
    }

    /**
     * @return Collection<int, Contact>
     */
    public function getUsers(): Collection
    {
        return $this->users;
    }

    public function addUser(Contact $user): self
    {
        if (! $this->users->contains($user)) {
            $this->users->add($user);

            if (! $user->getInvoices()->contains($this)) {
                $user->addInvoice($this);
            }
        }

        return $this;
    }

    public function removeUser(Contact $user): self
    {
        if ($this->users->removeElement($user)) {
            $user->removeInvoice($this);
        }

        return $this;
    }

    /**
     * Who an email about this invoice goes to: its own contacts or, when it
     * has none, its client's that have an email address. Not a getter: it is
     * no property of the invoice for the API to show.
     *
     * @return list<Contact>
     */
    public function recipients(): array
    {
        if (! $this->users->isEmpty()) {
            return array_values($this->users->toArray());
        }

        return array_values(array_filter(
            $this->client?->getContacts()->toArray() ?? [],
            static fn (Contact $contact): bool => trim((string) $contact->getEmail()) !== '',
        ));
    }

    /**
     * Puts those recipients on the invoice, before it is emailed. Once it is
     * saved, the automated reminders go to the same people.
     *
     * @return bool whether there is anyone to send it to
     */
    public function addressToRecipients(): bool
    {
        foreach ($this->recipients() as $contact) {
            $this->addUser($contact);
        }

        return ! $this->users->isEmpty();
    }

    public function __clone()
    {
        $originalLines = $this->lines;
        $this->lines = new ArrayCollection();
        foreach ($originalLines as $line) {
            $this->addLine(clone $line);
        }

        $this->setUuid(Uuid::v7());
    }

    /**
     * Empty while the invoice is a draft.
     */
    public function getInvoiceId(): string
    {
        return $this->invoiceId ?? '';
    }

    public function setInvoiceId(string $invoiceId): self
    {
        $this->invoiceId = '' === $invoiceId ? null : $invoiceId;

        return $this;
    }

    public function isNumbered(): bool
    {
        return null !== $this->invoiceId;
    }

    public function setId(Ulid $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getInvoiceDate(): DateTimeInterface
    {
        return $this->invoiceDate;
    }

    public function setInvoiceDate(DateTimeInterface $invoiceDate): self
    {
        $this->invoiceDate = $invoiceDate;

        return $this;
    }

    public function getDeliveryDate(): ?DateTimeImmutable
    {
        return $this->deliveryDate;
    }

    public function setDeliveryDate(?DateTimeInterface $deliveryDate): self
    {
        $this->deliveryDate = null === $deliveryDate ? null : DateTimeImmutable::createFromInterface($deliveryDate);

        return $this;
    }

    /**
     * The day the supply took place: the delivery date when there is one, the
     * invoice date otherwise.
     */
    public function getSupplyDate(): DateTimeInterface
    {
        return $this->deliveryDate ?? $this->invoiceDate;
    }

    /**
     * Whether the delivery date has to be printed: only when it is not the
     * invoice date, which is when the law asks for it.
     */
    public function hasDistinctDeliveryDate(): bool
    {
        return $this->deliveryDate instanceof DateTimeInterface
            && $this->deliveryDate->format('Y-m-d') !== $this->invoiceDate->format('Y-m-d');
    }

    #[Groups(['searchable'])]
    #[SerializedName('created')]
    public function getCreatedTimestamp(): ?int
    {
        return $this->created instanceof DateTimeInterface ? $this->created->getTimestamp() : null;
    }

    /**
     * @return list<string>
     */
    #[Groups(['searchable'])]
    public function getLineDescriptions(): array
    {
        return array_values(
            $this->lines
                ->map(static fn (Line $line) => $line->getDescription())
                ->filter(static fn (?string $d) => $d !== null && $d !== '')
                ->toArray()
        );
    }

    public function __toString(): string
    {
        return $this->invoiceId ?? '';
    }

    public function getRecurringInvoice(): ?RecurringInvoice
    {
        return $this->recurringInvoice;
    }

    public function setRecurringInvoice(?RecurringInvoice $recurringInvoice): void
    {
        $this->recurringInvoice = $recurringInvoice;
    }

    /**
     * @return Collection<int, InvoiceTax>
     */
    public function getInvoiceTaxes(): Collection
    {
        return $this->invoiceTaxes;
    }

    public function addInvoiceTax(InvoiceTax $invoiceTax): self
    {
        if (! $this->invoiceTaxes->contains($invoiceTax)) {
            $this->invoiceTaxes->add($invoiceTax);
            $invoiceTax->setInvoice($this);
        }

        return $this;
    }

    public function removeInvoiceTax(InvoiceTax $invoiceTax): self
    {
        if ($this->invoiceTaxes->removeElement($invoiceTax) && $invoiceTax->getInvoice() === $this) {
            $invoiceTax->setInvoice(null);
        }

        return $this;
    }

    public function journalKind(): RecordKind
    {
        return RecordKind::Invoice;
    }

    public function journalLabel(): string
    {
        return (string) $this->getInvoiceId();
    }
}
