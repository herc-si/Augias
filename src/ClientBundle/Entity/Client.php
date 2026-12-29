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

namespace Augias\ClientBundle\Entity;

use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use Augias\ClientBundle\Enum\ClientStatus;
use Augias\ClientBundle\Repository\ClientRepository;
use Augias\ClientBundle\Validator\Constraints\PrivateCustomerNeedsBooks;
use Augias\ClientBundle\Validator\Constraints\WithinPlanClientLimit;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Enum\RecordKind;
use Augias\CoreBundle\Journal\Journalled;
use Augias\CoreBundle\Traits\Entity\Archivable;
use Augias\CoreBundle\Traits\Entity\CompanyAware;
use Augias\CoreBundle\Traits\Entity\TimeStampable;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\MoneyBundle\Validator\Constraints\SupportedCurrency;
use Augias\PaymentBundle\Entity\Payment;
use Augias\QuoteBundle\Entity\Quote;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Validator\Constraints\BusinessClientNeedsSiret;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Money\Currency;
use Stringable;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute as Serialize;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use function array_values;
use function in_array;
use function sprintf;
use function trim;

#[ApiFilter(SearchFilter::class, properties: ['name' => 'partial', 'status' => 'exact'])]
#[ApiFilter(OrderFilter::class, properties: ['name'])]
#[ApiResource(
    types: ['https://schema.org/Corporation'],
    operations: [
        new Get(),
        new Post(),
        new GetCollection(),
        new Patch(),
        new Delete(),
    ],
    normalizationContext: [
        'groups' => ['client_api:read'],
        AbstractObjectNormalizer::SKIP_NULL_VALUES => false,
        AbstractObjectNormalizer::SKIP_UNINITIALIZED_VALUES => true,
    ],
    denormalizationContext: [
        'groups' => ['client_api:write'],
    ],
    validationContext: [
        'groups' => ['Default', 'api'],
    ],
)]
#[ORM\Table(name: Client::TABLE_NAME)]
#[ORM\Entity(repositoryClass: ClientRepository::class)]
#[ORM\HasLifecycleCallbacks]
// Two people may share a name, two businesses of the same name are one entered twice.
#[UniqueEntity(fields: ['name', 'isCompany'], message: 'client.name.already_used', repositoryMethod: 'findBusinessesNamed', errorPath: 'name')]
#[ORM\AssociationOverrides([new ORM\AssociationOverride(name: 'company', inversedBy: 'clients')])]
#[WithinPlanClientLimit]
#[PrivateCustomerNeedsBooks]
#[BusinessClientNeedsSiret]
class Client implements Stringable, Journalled
{
    final public const string TABLE_NAME = 'clients';

    use Archivable;
    use TimeStampable;
    use CompanyAware;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    #[Serialize\Groups(['client_api:read', 'searchable'])]
    private ?Ulid $id = null;

    #[ApiProperty(iris: ['https://schema.org/name'])]
    #[ORM\Column(name: 'name', type: Types::STRING, length: 125)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 125)]
    #[Serialize\Groups(['client_api:read', 'client_api:write', 'searchable'])]
    private ?string $name = null;

    #[ApiProperty(iris: ['https://schema.org/URL'])]
    #[ORM\Column(name: 'website', type: Types::STRING, length: 125, nullable: true)]
    #[Assert\Url]
    #[Assert\Length(max: 125)]
    #[Serialize\Groups(['client_api:read', 'client_api:write', 'searchable'])]
    private ?string $website = null;

    #[ApiProperty(writable: false, iris: ['https://schema.org/Text'])]
    #[ORM\Column(name: 'status', type: Types::STRING, length: 25, enumType: ClientStatus::class)]
    #[Serialize\Groups(['client_api:read', 'searchable'])]
    private ?ClientStatus $status = ClientStatus::Active;

    /**
     * Whether this party is billed BY this company (i.e. a normal client, the
     * original and still-default meaning of this entity). A record can be a
     * client, a supplier, or both — see {@see $isSupplier} — rather than
     * needing two separate records for the same real-world company.
     */
    #[ORM\Column(name: 'is_client', type: Types::BOOLEAN, options: ['default' => true])]
    #[Serialize\Groups(['client_api:read', 'client_api:write', 'searchable'])]
    private bool $isClient = true;

    /**
     * Whether this party bills THIS company — the accounts-payable role, see
     * {@see \Augias\BillBundle\Entity\Bill::$supplier}. Independent of
     * {@see $isClient}: a pure supplier (never invoiced) has this true and
     * `isClient` false.
     */
    #[ORM\Column(name: 'is_supplier', type: Types::BOOLEAN, options: ['default' => false])]
    #[Serialize\Groups(['client_api:read', 'client_api:write', 'searchable'])]
    private bool $isSupplier = false;

    /**
     * Whether this party is a registered business (has a SIRET/company
     * registration) rather than a private individual. Chosen explicitly in
     * {@see ClientType} ("Type de client"), never guessed from the name: it
     * used to follow whether the name was left blank, and a record edited
     * later flipped to a company. The one thing that decides how a sale is
     * declared: e-reported for an individual, invoiced electronically for a
     * business — which therefore needs a SIRET, see
     * {@see \Augias\TaxBundle\Validator\Constraints\BusinessClientNeedsSiretValidator}.
     */
    #[ORM\Column(name: 'is_company', type: Types::BOOLEAN, options: ['default' => true])]
    #[Serialize\Groups(['client_api:read', 'client_api:write', 'searchable'])]
    private bool $isCompany = true;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: true)]
    #[Serialize\Groups(['client_api:read', 'client_api:write', 'searchable'])]
    #[ApiProperty(
        openapiContext: [
            'type' => [
                'oneOf' => [
                    ['type' => 'string'],
                    ['type' => 'null'],
                ],
            ],
        ],
        jsonSchemaContext: [
            'type' => [
                'oneOf' => [
                    ['type' => 'string'],
                    ['type' => 'null'],
                ],
            ],
        ],
        // property: 'currency'
    )
    ]
    #[Assert\Length(min: 3, max: 3, exactMessage: 'client.constraint.currency_code.exact_length')]
    #[SupportedCurrency]
    private ?string $currencyCode = null;

    private Currency $currency;

    /**
     * @var Collection<int, TaxIdentifier>
     */
    #[ORM\OneToMany(targetEntity: TaxIdentifier::class, mappedBy: 'client', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Serialize\Groups(['client_api:read', 'client_api:write'])]
    private Collection $taxIdentifiers;

    /**
     * @var Collection<int, Contact>
     */
    #[ApiProperty(example: ['/api/clients/3fa85f64-5717-4562-b3fc-2c963f66afa6/contact/3fa85f64-5717-4562-b3fc-2c963f66afa6'], iris: ['https://schema.org/Person'])]
    #[ORM\OneToMany(targetEntity: Contact::class, mappedBy: 'client', cascade: ['persist', 'remove'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    // Without an explicit order the database is free to return contacts in any order, and
    // PostgreSQL does. Ids are ULIDs, so ordering by id is insertion order — what MySQL and
    // SQLite happened to give already, which is why this only ever surfaced on PostgreSQL.
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Assert\When(
        // A supplier only, a shop for one, may have nobody to name.
        expression: 'this.isClient() or not this.isSupplier()',
        constraints: [new Assert\Count(min: 1, minMessage: 'client.constraint.contacts.min', groups: ['form'])],
        // Only validate from the form.
        // API validation should not happen, since you should be able to
        // create clients without contacts
        // (Due to the REST nature of the API, the contacts are a separate resource)
        groups: ['form'],
    )]
    #[Assert\Valid(groups: ['form'])]
    #[Serialize\Groups(['client_api:read'])]
    private Collection $contacts;

    /**
     * @var Collection<int, Quote>
     */
    #[ORM\OneToMany(targetEntity: Quote::class, mappedBy: 'client', cascade: ['remove'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    #[ORM\OrderBy(['created' => 'DESC'])]
    #[Serialize\Groups(['client_api:read'])]
    #[ApiProperty(example: ['/api/quotes/3fa85f64-5717-4562-b3fc-2c963f66afa6'])]
    private Collection $quotes;

    /**
     * @var Collection<int, CreditNote>
     */
    #[ORM\OneToMany(targetEntity: CreditNote::class, mappedBy: 'client', cascade: ['remove'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    #[ORM\OrderBy(['created' => 'DESC'])]
    private Collection $creditNotes;

    /**
     * @var Collection<int, Invoice>
     */
    #[ORM\OneToMany(targetEntity: Invoice::class, mappedBy: 'client', cascade: ['remove'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    #[ORM\OrderBy(['created' => 'DESC'])]
    #[Serialize\Groups(['client_api:read'])]
    #[ApiProperty(example: ['/api/invoices/3fa85f64-5717-4562-b3fc-2c963f66afa6'])]
    private Collection $invoices;

    /**
     * @var Collection<int, RecurringInvoice>
     */
    #[ORM\OneToMany(targetEntity: RecurringInvoice::class, mappedBy: 'client', cascade: ['remove'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    #[ORM\OrderBy(['created' => 'DESC'])]
    #[Serialize\Groups(['client_api:read'])]
    #[ApiProperty(example: ['/api/recurring-invoices/3fa85f64-5717-4562-b3fc-2c963f66afa6'])]
    private Collection $recurringInvoices;

    /**
     * @var Collection<int, Payment>
     */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'client', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Serialize\Groups(['client_api:read'])]
    #[ApiProperty(example: ['/api/payments/3fa85f64-5717-4562-b3fc-2c963f66afa6'])]
    private Collection $payments;

    /**
     * @var Collection<int, Address>
     */
    #[ORM\OneToMany(targetEntity: Address::class, mappedBy: 'client', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Serialize\Groups(['client_api:read'])]
    #[ApiProperty(example: ['/api/clients/3fa85f64-5717-4562-b3fc-2c963f66afa6/address/3fa85f64-5717-4562-b3fc-2c963f66afa6'])]
    private Collection $addresses;

    /**
     * @var Collection<int, Intervention>
     */
    #[ORM\OneToMany(targetEntity: Intervention::class, mappedBy: 'client', cascade: ['remove'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    #[ORM\OrderBy(['date' => 'DESC', 'id' => 'DESC'])]
    private Collection $interventions;

    #[ApiProperty(
        openapiContext: ['type' => 'number'],
        jsonSchemaContext: ['type' => 'number'],
        iris: ['https://schema.org/MonetaryAmount'],
    )]
    #[ORM\OneToOne(targetEntity: Credit::class, mappedBy: 'client', cascade: ['persist', 'remove'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    #[Serialize\Groups(['client_api:read', 'client_api:write'])]
    private ?Credit $credit = null;

    public function __construct()
    {
        $this->id = new Ulid();
        $this->contacts = new ArrayCollection();
        $this->quotes = new ArrayCollection();
        $this->invoices = new ArrayCollection();
        $this->creditNotes = new ArrayCollection();
        $this->recurringInvoices = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->addresses = new ArrayCollection();
        $this->interventions = new ArrayCollection();
        $this->taxIdentifiers = new ArrayCollection();

        $this->setCredit(new Credit());
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function setId(Ulid $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getStatus(): ?ClientStatus
    {
        return $this->status;
    }

    public function setStatus(ClientStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isClient(): bool
    {
        return $this->isClient;
    }

    public function setIsClient(bool $isClient): self
    {
        $this->isClient = $isClient;

        return $this;
    }

    public function isSupplier(): bool
    {
        return $this->isSupplier;
    }

    public function setIsSupplier(bool $isSupplier): self
    {
        $this->isSupplier = $isSupplier;

        return $this;
    }

    /**
     * The name to choose a client by: two individuals may share theirs, so an
     * individual's comes with the address they are written to.
     */
    public function labelInLists(): string
    {
        $email = $this->isCompany ? '' : (string) ($this->contacts->first() ?: null)?->getEmail();

        return '' === $email ? (string) $this->name : sprintf('%s (%s)', $this->name, $email);
    }

    public function isCompany(): bool
    {
        return $this->isCompany;
    }

    public function setIsCompany(bool $isCompany): self
    {
        $this->isCompany = $isCompany;

        return $this;
    }

    #[Assert\Callback]
    public function validateHasARole(ExecutionContextInterface $context): void
    {
        if (! $this->isClient && ! $this->isSupplier) {
            $context->buildViolation('client.constraint.role_required')
                ->atPath('isClient')
                ->addViolation();
        }
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function setWebsite(string $website): self
    {
        $this->website = $website;

        return $this;
    }

    public function addContact(Contact $contact): self
    {
        $this->contacts->add($contact);
        $contact->setClient($this);

        return $this;
    }

    public function removeContact(Contact $contact): self
    {
        $this->contacts->removeElement($contact);

        return $this;
    }

    /**
     * @return Collection<int, Contact>
     */
    public function getContacts(): Collection
    {
        return $this->contacts;
    }

    public function addQuote(Quote $quote): self
    {
        $this->quotes->add($quote);
        $quote->setClient($this);

        return $this;
    }

    public function removeQuote(Quote $quote): self
    {
        $this->quotes->removeElement($quote);

        return $this;
    }

    /**
     * @return Collection<int, Quote>
     */
    public function getQuotes(): Collection
    {
        return $this->quotes;
    }

    public function addInvoice(Invoice $invoice): self
    {
        $this->invoices->add($invoice);
        $invoice->setClient($this);

        return $this;
    }

    public function removeInvoice(Invoice $invoice): self
    {
        $this->invoices->removeElement($invoice);

        return $this;
    }

    /**
     * @return Collection<int, CreditNote>
     */
    public function getCreditNotes(): Collection
    {
        return $this->creditNotes;
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function getInvoices(): Collection
    {
        return $this->invoices;
    }

    /**
     * Latest first.
     *
     * @return Collection<int, Intervention>
     */
    #[Serialize\Ignore]
    public function getInterventions(): Collection
    {
        return $this->interventions;
    }

    public function addRecurringInvoice(RecurringInvoice $invoice): self
    {
        $this->recurringInvoices->add($invoice);
        $invoice->setClient($this);

        return $this;
    }

    public function removeRecurringInvoice(RecurringInvoice $invoice): self
    {
        $this->recurringInvoices->removeElement($invoice);

        return $this;
    }

    /**
     * @return Collection<int, RecurringInvoice>
     */
    public function getRecurringInvoices(): Collection
    {
        return $this->recurringInvoices;
    }

    public function addPayment(Payment $payment): self
    {
        $this->payments->add($payment);
        $payment->setClient($this);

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

    public function addAddress(?Address $address): self
    {
        if ($address instanceof Address) {
            $this->addresses->add($address);
            $address->setClient($this);
        }

        return $this;
    }

    public function removeAddress(Address $address): self
    {
        $this->addresses->removeElement($address);

        return $this;
    }

    /**
     * @return Collection<int, Address>
     */
    public function getAddresses(): Collection
    {
        return $this->addresses;
    }

    /**
     * Carries the company down to the credit balance the constructor made.
     *
     * {@see CompanyListener} fills `company` on any entity that has not had one
     * set, from whichever company the request is for — which works for every
     * client created through a screen and for none created without a session.
     * A cron importing an electronic invoice from an unknown supplier creates
     * one, sets its company explicitly, and the credit created inside
     * `__construct()` used to be left behind: `NOT NULL constraint failed:
     * client_credit.company_id`, then a closed EntityManager taking the rest of
     * the batch with it.
     *
     * A client's credit balance cannot belong to another company than the
     * client, so the two are set together rather than left to each caller to
     * remember.
     */
    public function setCompany(Company $company): self
    {
        $this->company = $company;

        $this->credit?->setCompany($company);

        return $this;
    }

    public function getCredit(): Credit
    {
        return $this->credit;
    }

    public function setCredit(Credit $credit): self
    {
        $this->credit = $credit;
        $credit->setClient($this);

        return $this;
    }

    public function getCurrencyCode(): ?string
    {
        return $this->currencyCode;
    }

    public function setCurrencyCode(?string $currencyCode): self
    {
        $this->currencyCode = $currencyCode;

        return $this;
    }

    public function getCurrency(): Currency
    {
        if (! isset($this->currency) && null !== $this->currencyCode) {
            $this->currency = new Currency($this->currencyCode);
        }

        return $this->currency;
    }

    public function setCurrency(Currency $currency): self
    {
        $this->currency = $currency;

        return $this;
    }

    /**
     * @return Collection<int, TaxIdentifier>
     */
    public function getTaxIdentifiers(): Collection
    {
        return $this->taxIdentifiers;
    }

    public function addTaxIdentifier(TaxIdentifier $taxIdentifier): self
    {
        if (! $this->taxIdentifiers->contains($taxIdentifier)) {
            $this->taxIdentifiers->add($taxIdentifier);
            $taxIdentifier->setClient($this);
        }

        return $this;
    }

    public function removeTaxIdentifier(TaxIdentifier $taxIdentifier): self
    {
        if ($this->taxIdentifiers->removeElement($taxIdentifier) && $taxIdentifier->getClient() === $this) {
            $taxIdentifier->setClient(null);
        }

        return $this;
    }

    public function getSiret(): ?string
    {
        return $this->fiscalIdentifier(TaxIdentifierType::SIRET);
    }

    public function setSiret(?string $siret): self
    {
        return $this->setFiscalIdentifier(TaxIdentifierType::SIRET, $siret);
    }

    public function getSiren(): ?string
    {
        return $this->fiscalIdentifier(TaxIdentifierType::SIREN);
    }

    public function setSiren(?string $siren): self
    {
        return $this->setFiscalIdentifier(TaxIdentifierType::SIREN, $siren);
    }

    public function getVatNumber(): ?string
    {
        return $this->fiscalIdentifier(TaxIdentifierType::VAT_NUMBER);
    }

    public function setVatNumber(?string $vatNumber): self
    {
        return $this->setFiscalIdentifier(TaxIdentifierType::VAT_NUMBER, $vatNumber);
    }

    /**
     * Every identifier but the three that have fields of their own — what the
     * form's list shows.
     *
     * @return list<TaxIdentifier>
     */
    public function getOtherTaxIdentifiers(): array
    {
        return array_values($this->taxIdentifiers->filter(
            static fn (TaxIdentifier $identifier): bool => ! in_array($identifier->getLabel(), TaxIdentifierType::PROMINENT_LABELS, true),
        )->toArray());
    }

    public function addOtherTaxIdentifier(TaxIdentifier $taxIdentifier): self
    {
        return $this->addTaxIdentifier($taxIdentifier);
    }

    public function removeOtherTaxIdentifier(TaxIdentifier $taxIdentifier): self
    {
        return $this->removeTaxIdentifier($taxIdentifier);
    }

    /**
     * The SIRET, SIREN or VAT number are stored as identifiers like any
     * other — the invoice, the e-invoice and the supplier matching all read
     * them there — and only the form shows them apart.
     */
    private function fiscalIdentifier(string $label): ?string
    {
        foreach ($this->taxIdentifiers as $identifier) {
            if ($identifier->getLabel() === $label) {
                return $identifier->getValue();
            }
        }

        return null;
    }

    /**
     * Set, changed, or removed when emptied — one identifier per label.
     */
    private function setFiscalIdentifier(string $label, ?string $value): self
    {
        $value = null === $value ? '' : trim($value);

        foreach ($this->taxIdentifiers as $identifier) {
            if ($identifier->getLabel() !== $label) {
                continue;
            }

            if ('' === $value) {
                $this->removeTaxIdentifier($identifier);
            } else {
                $identifier->setValue($value);
            }

            return $this;
        }

        if ('' !== $value) {
            $this->addTaxIdentifier(new TaxIdentifier()->setLabel($label)->setValue($value));
        }

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }

    /**
     * @return iterable<Invoice>
     */
    public function getOutstandingInvoices(): iterable
    {
        foreach ($this->invoices as $invoice) {
            if (in_array($invoice->getStatus(), [InvoiceStatus::Pending, InvoiceStatus::Overdue], true) && $invoice->getBalance()->isPositive()) {
                yield $invoice;
            }
        }
    }

    public function journalKind(): RecordKind
    {
        return RecordKind::Client;
    }

    public function journalLabel(): string
    {
        return (string) $this->getName();
    }
}
