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

namespace Augias\ClientBundle\Listener\Doctrine;

use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\CoreBundle\Storage\DocumentStorage;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/**
 * A photograph's files go with its row.
 */
#[AsEntityListener(event: Events::postRemove, entity: InterventionPhoto::class)]
final readonly class InterventionPhotoFileListener
{
    public function __construct(
        private DocumentStorage $storage,
    ) {
    }

    public function postRemove(InterventionPhoto $photo): void
    {
        $this->storage->remove($photo->getStoragePath());
        $this->storage->remove($photo->getThumbnailPath());
    }
}
