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

use Augias\CatalogBundle\Entity\Product;
use Augias\ClientBundle\Repository\InterventionSupplyRepository;
use Augias\CoreBundle\Doctrine\Type\QuantityType;
use Augias\CoreBundle\Enum\QuantityUnit;
use Augias\CoreBundle\Traits\Entity\CompanyAware;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\Exception\MathException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What was used or spent on an intervention: a product of the catalogue, hours,
 * or anything else. What and how much only: the price is the catalogue's on the
 * day it is invoiced, or is entered then.
 */
#[ORM\Table(name: InterventionSupply::TABLE_NAME)]
#[ORM\Entity(repositoryClass: InterventionSupplyRepository::class)]
class InterventionSupply
{
    final public const string TABLE_NAME = 'client_intervention_supplies';

    use CompanyAware;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[ORM\ManyToOne(targetEntity: Intervention::class, inversedBy: 'supplies')]
    #[ORM\JoinColumn(name: 'intervention_id', nullable: false, onDelete: 'CASCADE')]
    private Intervention $intervention;

    /** Gone from the catalogue, what was used is still named by the description. */
    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', nullable: true, onDelete: 'SET NULL')]
    private ?Product $product = null;

    #[ORM\Column(name: 'description', type: Types::STRING, length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $description = '';

    #[ORM\Column(name: 'quantity', type: QuantityType::NAME, precision: QuantityType::PRECISION, scale: QuantityType::SCALE)]
    private BigNumber $qty;

    #[ORM\Column(name: 'unit', type: Types::STRING, length: 16, enumType: QuantityUnit::class)]
    private QuantityUnit $unit = QuantityUnit::Unit;

    public function __construct()
    {
        $this->qty = BigDecimal::one();
    }

    public function getId(): ?Ulid
    {
        return $this->id;
    }

    public function getIntervention(): Intervention
    {
        return $this->intervention;
    }

    public function setIntervention(Intervention $intervention): self
    {
        $this->intervention = $intervention;

        return $this;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): self
    {
        $this->product = $product;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = (string) $description;

        return $this;
    }

    public function getQty(): BigNumber
    {
        return $this->qty;
    }

    /**
     * An emptied field hands over null, which reads as none: refused below.
     *
     * @throws MathException
     */
    public function setQty(?BigNumber $qty): self
    {
        $this->qty = QuantityType::normalize($qty ?? BigDecimal::zero());

        return $this;
    }

    /** Below 14 digits before the decimal point, which is what the column holds. */
    #[Assert\IsTrue(message: 'client.intervention.supply.quantity')]
    public function isQtyValid(): bool
    {
        return $this->qty->isPositive() && $this->qty->isLessThan(1_000_000_000);
    }

    public function getUnit(): QuantityUnit
    {
        return $this->unit;
    }

    public function setUnit(QuantityUnit $unit): self
    {
        $this->unit = $unit;

        return $this;
    }
}
