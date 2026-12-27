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

namespace Augias\CoreBundle\Entity;

use const PHP_URL_HOST;
use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\ClientBundle\Entity\Credit;
use Augias\CoreBundle\Company\ClosureReason;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteAllocation;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\InvoiceReminder;
use Augias\InvoiceBundle\Entity\Line as InvoieLine;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\NotificationBundle\Entity\TransportSetting;
use Augias\NotificationBundle\Entity\UserNotification;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\QuoteBundle\Entity\Line as QuoteLine;
use Augias\QuoteBundle\Entity\Quote;
use Augias\SettingsBundle\Entity\Setting;
use Augias\TaxBundle\Entity\Tax;
use Augias\UserBundle\Entity\ApiToken;
use Augias\UserBundle\Entity\ApiTokenHistory;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserInvitation;
use Augias\UserBundle\Enum\CompanyRole;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SolidWorx\Platform\PlatformBundle\Feature\SubscribableInterface;
use Stringable;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use function function_exists;
use function idn_to_ascii;
use function is_string;
use function parse_url;
use function preg_replace;
use function rtrim;
use function str_contains;
use function strtolower;
use function trim;

#[ORM\Table(name: Company::TABLE_NAME)]
#[ORM\Entity(repositoryClass: CompanyRepository::class)]
#[UniqueEntity(fields: ['customDomain'], ignoreNull: true)]
class Company implements Stringable, SubscribableInterface
{
    final public const string TABLE_NAME = 'companies';

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\NotBlank()]
    #[Assert\Length(max: 45, maxMessage: 'The company name cannot be longer than {{ limit }} characters.')]
    private string $name;

    /**
     * @var Collection<int, Membership>
     */
    #[ORM\OneToMany(targetEntity: Membership::class, mappedBy: 'company', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $memberships;

    #[Assert\NotBlank()]
    public ?string $currency = '';

    /**
     * When the company goes, once its owner has asked for it to be closed.
     *
     * Not at once: until this date the company is read-only, its data can be
     * taken out, and the owner can change their mind. Then it is deleted,
     * issued invoices and all — keeping them is the company's obligation,
     * not the service's, which is what the owner is told when they ask.
     */
    #[ORM\Column(name: 'closes_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $closesAt = null;

    /**
     * When the owner turned the built-in assistant on, having been told that
     * questions and the data that answers them go to the AI provider; null
     * while it is off, as it is to begin with.
     */
    #[ORM\Column(name: 'assistant_enabled_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $assistantEnabledAt = null;

    /** Who turned it on, as they signed in then. */
    #[ORM\Column(name: 'assistant_enabled_by', type: Types::STRING, length: 180, nullable: true)]
    private ?string $assistantEnabledBy = null;

    /**
     * When the last reminder that the closure is near went out — once per
     * closure, so that a daily task does not send it every day.
     */
    #[ORM\Column(name: 'closure_reminded_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $closureRemindedAt = null;

    /**
     * PME, ETI or GE, as the State's register of companies gives it: a mid-sized
     * or large company reports its sales a year before a small one. Null until
     * the register has been asked, read as a small company.
     */
    #[ORM\Column(name: 'size_category', type: Types::STRING, length: 8, nullable: true)]
    private ?string $sizeCategory = null;

    /**
     * When the closure in force was scheduled. The company has been read-only
     * since, so an archive made after this moment holds everything; one left
     * over from a closure that was called off does not.
     */
    #[ORM\Column(name: 'closure_scheduled_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $closureScheduledAt = null;

    /**
     * Asked for by the owner, or following the end of the subscription —
     * what the people are told, and how it is called off, differ.
     */
    #[ORM\Column(name: 'closure_reason', type: Types::STRING, length: 32, nullable: true, enumType: ClosureReason::class)]
    private ?ClosureReason $closureReason = null;

    #[ORM\Column(name: 'custom_domain', type: Types::STRING, length: 253, unique: true, nullable: true)]
    #[Assert\Length(max: 253)]
    #[Assert\Hostname(requireTld: true)]
    private ?string $customDomain = null;

    /**
     * Here to pay for the companies its owner looks after, and nothing else:
     * its own invoices and books are kept elsewhere, so none of their pages
     * opens in it (see CompanyAccess), and it takes no place in its plan.
     */
    #[ORM\Column(name: 'clients_only', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $clientsOnly = false;

    // Related entities: Only added here to enable orphan removal
    /**
     * @var Collection<int, ApiTokenHistory>
     */
    #[ORM\OneToMany(targetEntity: ApiTokenHistory::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $apiTokenHistories;

    /**
     * @var Collection<int, Tax>
     */
    #[ORM\OneToMany(targetEntity: Tax::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $taxes;

    /**
     * @var Collection<int, Address>
     */
    #[ORM\OneToMany(targetEntity: Address::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $addresses;

    /**
     * @var Collection<int, Client>
     */
    #[ORM\OneToMany(targetEntity: Client::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $clients;

    /**
     * @var Collection<int, Contact>
     */
    #[ORM\OneToMany(targetEntity: Contact::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $contacts;

    /**
     * @var Collection<int, Credit>
     */
    #[ORM\OneToMany(targetEntity: Credit::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $credit;

    /**
     * @var Collection<int, UserInvitation>
     */
    #[ORM\OneToMany(targetEntity: UserInvitation::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $userInvitations;

    /**
     * @var Collection<int, ApiToken>
     */
    #[ORM\OneToMany(targetEntity: ApiToken::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $apiTokens;

    /**
     * @var Collection<int, Setting>
     */
    #[ORM\OneToMany(targetEntity: Setting::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $settings;

    /**
     * @var Collection<int, Quote>
     */
    #[ORM\OneToMany(targetEntity: Quote::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $quotes;

    /**
     * @var Collection<int, QuoteLine>
     */
    #[ORM\OneToMany(targetEntity: QuoteLine::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $quoteLines;

    /**
     * @var Collection<int, PaymentMethod>
     */
    #[ORM\OneToMany(targetEntity: PaymentMethod::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $paymentMethods;

    /**
     * @var Collection<int, Payment>
     */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $payments;

    /**
     * @var Collection<int, UserNotification>
     */
    #[ORM\OneToMany(targetEntity: UserNotification::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $userNotifications;

    /**
     * @var Collection<int, TransportSetting>
     */
    #[ORM\OneToMany(targetEntity: TransportSetting::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $transportSettings;

    /**
     * @var Collection<int, Invoice>
     */
    #[ORM\OneToMany(targetEntity: Invoice::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $invoices;

    /**
     * @var Collection<int, CreditNoteAllocation>
     */
    #[ORM\OneToMany(targetEntity: CreditNoteAllocation::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $creditNoteAllocations;

    /**
     * @var Collection<int, CreditNote>
     */
    #[ORM\OneToMany(targetEntity: CreditNote::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $creditNotes;

    /**
     * @var Collection<int, RecurringInvoice>
     */
    #[ORM\OneToMany(targetEntity: RecurringInvoice::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $recurringInvoices;

    /**
     * @var Collection<int, InvoieLine>
     */
    #[ORM\OneToMany(targetEntity: InvoieLine::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $invoiceLines;

    /**
     * @var Collection<int, InvoiceReminder>
     */
    #[ORM\OneToMany(targetEntity: InvoiceReminder::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $invoiceReminders;

    /**
     * @var Collection<int, ElectronicInvoiceProviderSetting>
     */
    #[ORM\OneToMany(targetEntity: ElectronicInvoiceProviderSetting::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $electronicInvoiceProviderSettings;

    /**
     * @var Collection<int, ElectronicInvoiceSubmission>
     */
    #[ORM\OneToMany(targetEntity: ElectronicInvoiceSubmission::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
    public Collection $electronicInvoiceSubmissions;

    public function __construct()
    {
        $this->apiTokenHistories = new ArrayCollection();
        $this->taxes = new ArrayCollection();
        $this->addresses = new ArrayCollection();
        $this->clients = new ArrayCollection();
        $this->contacts = new ArrayCollection();
        $this->credit = new ArrayCollection();
        $this->userInvitations = new ArrayCollection();
        $this->apiTokens = new ArrayCollection();
        $this->settings = new ArrayCollection();
        $this->quotes = new ArrayCollection();
        $this->quoteLines = new ArrayCollection();
        $this->paymentMethods = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->userNotifications = new ArrayCollection();
        $this->transportSettings = new ArrayCollection();
        $this->invoices = new ArrayCollection();
        $this->creditNotes = new ArrayCollection();
        $this->creditNoteAllocations = new ArrayCollection();
        $this->recurringInvoices = new ArrayCollection();
        $this->invoiceLines = new ArrayCollection();
        $this->memberships = new ArrayCollection();
        $this->invoiceReminders = new ArrayCollection();
        $this->electronicInvoiceProviderSettings = new ArrayCollection();
        $this->electronicInvoiceSubmissions = new ArrayCollection();
        $this->id = new Ulid();
    }

    public function getId(): Ulid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }

    /**
     * @return Collection<int, User>
     */
    public function getUsers(): Collection
    {
        return $this->memberships->map(static fn (Membership $membership): User => $membership->getUser());
    }

    /**
     * @return Collection<int, Membership>
     */
    public function getMemberships(): Collection
    {
        return $this->memberships;
    }

    public function addUser(User $user, CompanyRole $role = CompanyRole::Admin): self
    {
        $user->addCompany($this, $role);

        return $this;
    }

    public function removeUser(User $user): self
    {
        $user->removeCompany($this);

        return $this;
    }

    public function getClosesAt(): ?DateTimeImmutable
    {
        return $this->closesAt;
    }

    public function isClosing(): bool
    {
        return $this->closesAt instanceof DateTimeImmutable;
    }

    public function scheduleClosure(DateTimeImmutable $closesAt, ClosureReason $reason = ClosureReason::Requested): self
    {
        $this->closesAt = $closesAt;
        $this->closureRemindedAt = null;
        $this->closureReason = $reason;
        $this->closureScheduledAt = CarbonImmutable::now();

        return $this;
    }

    public function getClosureReason(): ?ClosureReason
    {
        return $this->closesAt instanceof DateTimeImmutable ? $this->closureReason ?? ClosureReason::Requested : null;
    }

    public function cancelClosure(): self
    {
        $this->closesAt = null;
        $this->closureRemindedAt = null;
        $this->closureReason = null;
        $this->closureScheduledAt = null;

        return $this;
    }

    public function isClientsOnly(): bool
    {
        return $this->clientsOnly;
    }

    public function setClientsOnly(bool $clientsOnly): self
    {
        $this->clientsOnly = $clientsOnly;

        return $this;
    }

    public function isAssistantEnabled(): bool
    {
        return $this->assistantEnabledAt instanceof DateTimeImmutable;
    }

    public function getAssistantEnabledAt(): ?DateTimeImmutable
    {
        return $this->assistantEnabledAt;
    }

    public function getAssistantEnabledBy(): ?string
    {
        return $this->assistantEnabledBy;
    }

    public function enableAssistant(DateTimeImmutable $at, string $by): self
    {
        $this->assistantEnabledAt = $at;
        $this->assistantEnabledBy = $by;

        return $this;
    }

    public function disableAssistant(): self
    {
        $this->assistantEnabledAt = null;
        $this->assistantEnabledBy = null;

        return $this;
    }

    public function getClosureScheduledAt(): ?DateTimeImmutable
    {
        return $this->closureScheduledAt;
    }

    public function getClosureRemindedAt(): ?DateTimeImmutable
    {
        return $this->closureRemindedAt;
    }

    public function markClosureReminded(DateTimeImmutable $at): self
    {
        $this->closureRemindedAt = $at;

        return $this;
    }

    public function getSizeCategory(): ?string
    {
        return $this->sizeCategory;
    }

    public function setSizeCategory(?string $sizeCategory): self
    {
        $this->sizeCategory = $sizeCategory;

        return $this;
    }

    public function getCustomDomain(): ?string
    {
        return $this->customDomain;
    }

    public function setCustomDomain(?string $customDomain): self
    {
        $this->customDomain = self::normalizeCustomDomain($customDomain);

        return $this;
    }

    public static function normalizeCustomDomain(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (str_contains($value, '://')) {
            $host = parse_url($value, PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $value = $host;
            }
        }

        // strip path / query / fragment if any leaked in
        $value = preg_replace('~[/?#].*$~', '', $value) ?? $value;
        $value = preg_replace('~:\d+$~', '', $value) ?? $value;
        $value = rtrim($value, '.');
        $value = strtolower($value);

        if (function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($value);
            if (is_string($ascii) && $ascii !== '') {
                $value = $ascii;
            }
        }

        return $value === '' ? null : $value;
    }
}
