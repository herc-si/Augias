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
use Augias\BillBundle\Repository\BillCreditAllocationRepository;
use Augias\CoreBundle\Doctrine\Type\BigIntegerType;
use Augias\CoreBundle\Traits\Entity\CompanyAware;
use Augias\CoreBundle\Traits\Entity\TimeStampable;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * One use of a supplier's credit note: an amount set against a purchase from
 * the same supplier, or paid back by the supplier — the accounts-payable
 * mirror of {@see \Augias\InvoiceBundle\Entity\CreditNoteAllocation}.
 *
 * A credit note is used up when its allocations reach its total, and a
 * purchase is settled when its payments and the offsets set against it do.
 */
#[ORM\Table(name: BillCreditAllocation::TABLE_NAME)]
#[ORM\Entity(repositoryClass: BillCreditAllocationRepository::class)]
class BillCreditAllocation
{
    final public const string TABLE_NAME = 'bill_credit_allocations';

    use CompanyAware;
    use TimeStampable;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[ORM\ManyToOne(targetEntity: Bill::class, inversedBy: 'creditUses')]
    #[ORM\JoinColumn(name: 'credit_note_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Bill $creditNote;

    /** The purchase it was set against; null for a refund. */
    #[ORM\ManyToOne(targetEntity: Bill::class, inversedBy: 'creditOffsets')]
    #[ORM\JoinColumn(name: 'bill_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Bill $bill = null;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 20, enumType: BillCreditKind::class)]
    private BillCreditKind $kind;

    #[ORM\Column(name: 'amount', type: BigIntegerType::NAME)]
    private BigNumber $amount;

    #[ORM\Column(name: 'allocated_on', type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $allocatedOn;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    public function __construct()
    {
        $this->amount = BigInteger::zero();
        $this->allocatedOn = new DateTimeImmutable('today');
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function getCreditNote(): Bill
    {
        return $this->creditNote;
    }

    public function setCreditNote(Bill $creditNote): self
    {
        $this->creditNote = $creditNote;

        return $this;
    }

    public function getBill(): ?Bill
    {
        return $this->bill;
    }

    public function setBill(?Bill $bill): self
    {
        $this->bill = $bill;

        return $this;
    }

    public function getKind(): BillCreditKind
    {
        return $this->kind;
    }

    public function setKind(BillCreditKind $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function getAmount(): BigNumber
    {
        return $this->amount;
    }

    public function setAmount(BigNumber | int | string $amount): self
    {
        $this->amount = BigInteger::of($amount);

        return $this;
    }

    public function getAllocatedOn(): DateTimeImmutable
    {
        return $this->allocatedOn;
    }

    public function setAllocatedOn(DateTimeImmutable $allocatedOn): self
    {
        $this->allocatedOn = $allocatedOn;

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
}
