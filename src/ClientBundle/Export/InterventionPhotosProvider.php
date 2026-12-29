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

namespace Augias\ClientBundle\Export;

use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\ClientBundle\Repository\InterventionPhotoRepository;
use Augias\CoreBundle\Export\Attachment\ExportAttachment;
use Augias\CoreBundle\Export\Attachment\ExportAttachmentProvider;
use Augias\CoreBundle\Storage\DocumentStorage;
use Generator;
use RuntimeException;
use function file_get_contents;
use function sprintf;

/**
 * The photographs of a company's interventions, for its export.
 */
final readonly class InterventionPhotosProvider implements ExportAttachmentProvider
{
    public function __construct(
        private InterventionPhotoRepository $photos,
        private DocumentStorage $storage,
    ) {
    }

    public function attachments(): Generator
    {
        /** @var InterventionPhoto $photo */
        foreach ($this->photos->findAll() as $photo) {
            try {
                $path = $this->storage->path($photo->getStoragePath());
            } catch (RuntimeException) {
                // The row outlived its file; there is nothing to hand over.
                continue;
            }

            yield new ExportAttachment(
                sprintf('interventions/%s/%s.jpg', $photo->getIntervention()->getId(), $photo->getId()),
                static fn (): string => (string) file_get_contents($path),
            );
        }
    }
}
