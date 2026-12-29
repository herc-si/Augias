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

use Augias\ClientBundle\Repository\InterventionRepository;
use Augias\CoreBundle\Traits\Entity\CompanyAware;
use Augias\CoreBundle\Traits\Entity\TimeStampable;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Work done for a client on a given day, with the photographs that show it.
 *
 * Internal: neither the text nor the photographs reach the client.
 *
 * @see \Augias\ClientBundle\Tests\Functional\InterventionTest
 */
#[ORM\Table(name: Intervention::TABLE_NAME)]
#[ORM\Index(name: 'idx_client_interventions_client_date', columns: ['client_id', 'intervention_date'])]
#[ORM\Entity(repositoryClass: InterventionRepository::class)]
class Intervention
{
    final public const string TABLE_NAME = 'client_interventions';

    /** A year of photographs of one site belongs in several interventions. */
    final public const int MAX_PHOTOS = 30;

    use CompanyAware;
    use TimeStampable;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[ORM\ManyToOne(targetEntity: Client::class, inversedBy: 'interventions')]
    #[ORM\JoinColumn(name: 'client_id', nullable: false, onDelete: 'CASCADE')]
    private Client $client;

    #[ORM\Column(name: 'title', type: Types::STRING, length: 125)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 125)]
    private string $title = '';

    #[ORM\Column(name: 'intervention_date', type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $date;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 5000)]
    private ?string $description = null;

    /** Free text: whoever did the work does not always have an account. */
    #[ORM\Column(name: 'performed_by', type: Types::STRING, length: 125, nullable: true)]
    #[Assert\Length(max: 125)]
    private ?string $performedBy = null;

    #[ORM\ManyToOne(targetEntity: Quote::class)]
    #[ORM\JoinColumn(name: 'quote_id', nullable: true, onDelete: 'SET NULL')]
    private ?Quote $quote = null;

    #[ORM\ManyToOne(targetEntity: Invoice::class)]
    #[ORM\JoinColumn(name: 'invoice_id', nullable: true, onDelete: 'SET NULL')]
    private ?Invoice $invoice = null;

    /**
     * @var Collection<int, InterventionPhoto>
     */
    #[ORM\OneToMany(targetEntity: InterventionPhoto::class, mappedBy: 'intervention', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Assert\Valid]
    private Collection $photos;

    /**
     * @var Collection<int, InterventionSupply>
     */
    #[ORM\OneToMany(targetEntity: InterventionSupply::class, mappedBy: 'intervention', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Assert\Valid]
    #[Assert\Count(max: 100)]
    private Collection $supplies;

    public function __construct()
    {
        $this->date = new DateTimeImmutable('today');
        $this->photos = new ArrayCollection();
        $this->supplies = new ArrayCollection();
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function getClient(): Client
    {
        return $this->client;
    }

    public function setClient(Client $client): self
    {
        $this->client = $client;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(?string $title): self
    {
        $this->title = (string) $title;

        return $this;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    /**
     * An emptied date field hands over null: the form refuses it, and the day
     * already known is kept meanwhile.
     */
    public function setDate(?DateTimeImmutable $date): self
    {
        $this->date = $date ?? $this->date;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getPerformedBy(): ?string
    {
        return $this->performedBy;
    }

    public function setPerformedBy(?string $performedBy): self
    {
        $this->performedBy = $performedBy;

        return $this;
    }

    public function getQuote(): ?Quote
    {
        return $this->quote;
    }

    public function setQuote(?Quote $quote): self
    {
        $this->quote = $quote;

        return $this;
    }

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function setInvoice(?Invoice $invoice): self
    {
        $this->invoice = $invoice;

        return $this;
    }

    /**
     * @return Collection<int, InterventionPhoto>
     */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function addPhoto(InterventionPhoto $photo): self
    {
        $this->photos->add($photo);
        $photo->setIntervention($this);

        return $this;
    }

    public function removePhoto(InterventionPhoto $photo): self
    {
        $this->photos->removeElement($photo);

        return $this;
    }

    /**
     * @return Collection<int, InterventionSupply>
     */
    public function getSupplies(): Collection
    {
        return $this->supplies;
    }

    public function addSupply(InterventionSupply $supply): self
    {
        $this->supplies->add($supply);
        $supply->setIntervention($this);

        return $this;
    }

    public function removeSupply(InterventionSupply $supply): self
    {
        $this->supplies->removeElement($supply);

        return $this;
    }
}
