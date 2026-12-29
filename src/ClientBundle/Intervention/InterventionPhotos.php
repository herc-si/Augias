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

namespace Augias\ClientBundle\Intervention;

use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\CoreBundle\Storage\DocumentStorage;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Adds photographs to an intervention, reduced.
 */
final readonly class InterventionPhotos
{
    public function __construct(
        private PhotoReducer $reducer,
        private DocumentStorage $storage,
    ) {
    }

    /**
     * All of them or none: they are all read before any is written.
     *
     * @param iterable<UploadedFile> $files
     *
     * @throws UnreadablePhoto
     */
    public function add(Intervention $intervention, iterable $files): void
    {
        $company = $intervention->getClient()->getCompany();
        $reduced = [];

        foreach ($files as $file) {
            $reduced[] = [$file->getClientOriginalName(), $this->reducer->reduce($file->getPathname())];
        }

        foreach ($reduced as [$name, $photo]) {
            $row = InterventionPhoto::of(
                $this->storage->storeContent($photo['full'], 'image/jpeg', 'jpg', $name, $company),
                $this->storage->storeContent($photo['thumbnail'], 'image/jpeg', 'jpg', $name, $company),
            );
            $row->setCompany($company);
            $intervention->addPhoto($row);
        }
    }
}
