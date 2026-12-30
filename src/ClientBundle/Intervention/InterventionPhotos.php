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

namespace Augias\ClientBundle\Intervention;

use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\CoreBundle\Storage\DocumentStorage;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use function strlen;

/**
 * Adds photographs to an intervention, reduced.
 */
final readonly class InterventionPhotos
{
    public function __construct(
        private PhotoReducer $reducer,
        private DocumentStorage $storage,
        private PhotoRoom $room,
    ) {
    }

    /**
     * All of them or none: they are all read before any is written.
     *
     * @param iterable<UploadedFile> $files
     * @param int                    $freed bytes given back by the photographs deleted at the same time
     *
     * @throws UnreadablePhoto
     * @throws NoRoomForPhotos
     */
    public function add(Intervention $intervention, iterable $files, int $freed = 0): void
    {
        $company = $intervention->getClient()->getCompany();
        $reduced = [];
        $added = 0;

        foreach ($files as $file) {
            $photo = $this->reducer->reduce($file->getPathname());
            $reduced[] = [$file->getClientOriginalName(), $photo];
            // What is kept counts, not what was sent.
            $added += strlen($photo['full']) + strlen($photo['thumbnail']);
        }

        if ($reduced === []) {
            return;
        }

        $usage = $this->room->of($company);

        if ($usage instanceof PhotoUsage && ! $usage->hasRoomFor($added, $freed)) {
            throw new NoRoomForPhotos($usage);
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
