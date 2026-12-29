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

use Augias\ClientBundle\Repository\InterventionPhotoRepository;
use Augias\CoreBundle\Storage\StoredDocument;
use Augias\CoreBundle\Traits\Entity\CompanyAware;
use Augias\CoreBundle\Traits\Entity\TimeStampable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UlidGenerator;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Validator\Constraints as Assert;
use function mb_substr;

/**
 * A photograph of an intervention: always a reduced JPEG made here, never the
 * file that was sent, which may say where it was taken.
 *
 * @see \Augias\ClientBundle\Intervention\PhotoReducer
 */
#[ORM\Table(name: InterventionPhoto::TABLE_NAME)]
#[ORM\Entity(repositoryClass: InterventionPhotoRepository::class)]
class InterventionPhoto
{
    final public const string TABLE_NAME = 'client_intervention_photos';

    use CompanyAware;
    use TimeStampable;

    #[ORM\Column(name: 'id', type: UlidType::NAME)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UlidGenerator::class)]
    private ?Ulid $id = null;

    #[ORM\ManyToOne(targetEntity: Intervention::class, inversedBy: 'photos')]
    #[ORM\JoinColumn(name: 'intervention_id', nullable: false, onDelete: 'CASCADE')]
    private Intervention $intervention;

    #[ORM\Column(name: 'caption', type: Types::STRING, length: 125, nullable: true)]
    #[Assert\Length(max: 125)]
    private ?string $caption = null;

    /** Shown to the client with their invoice; never unless it is said. */
    #[ORM\Column(name: 'client_visible', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $clientVisible = false;

    /** The name the file had when it was sent — a label, never a path. */
    #[ORM\Column(name: 'filename', type: Types::STRING, length: 255)]
    private string $filename;

    /** In bytes, both sizes together. */
    #[ORM\Column(name: 'size', type: Types::INTEGER)]
    private int $size;

    #[ORM\Column(name: 'storage_path', type: Types::STRING, length: 255)]
    private string $storagePath;

    #[ORM\Column(name: 'thumbnail_path', type: Types::STRING, length: 255)]
    private string $thumbnailPath;

    public static function of(StoredDocument $photo, StoredDocument $thumbnail): self
    {
        $self = new self();
        $self->filename = mb_substr($photo->filename, 0, 255);
        $self->size = $photo->size + $thumbnail->size;
        $self->storagePath = $photo->storagePath;
        $self->thumbnailPath = $thumbnail->storagePath;

        return $self;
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

    public function getCaption(): ?string
    {
        return $this->caption;
    }

    public function setCaption(?string $caption): self
    {
        $this->caption = $caption;

        return $this;
    }

    public function isClientVisible(): bool
    {
        return $this->clientVisible;
    }

    public function setClientVisible(bool $clientVisible): self
    {
        $this->clientVisible = $clientVisible;

        return $this;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getStoragePath(): string
    {
        return $this->storagePath;
    }

    public function getThumbnailPath(): string
    {
        return $this->thumbnailPath;
    }
}
