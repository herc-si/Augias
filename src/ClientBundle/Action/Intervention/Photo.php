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

namespace Augias\ClientBundle\Action\Intervention;

use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\CoreBundle\Storage\DocumentStorage;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shows a photograph to a member of the company, whole or as a thumbnail.
 */
final readonly class Photo
{
    public function __construct(
        private DocumentStorage $storage,
    ) {
    }

    public function __invoke(InterventionPhoto $photo, string $size, Request $request): BinaryFileResponse
    {
        try {
            $path = $this->storage->path('thumbnail' === $size ? $photo->getThumbnailPath() : $photo->getStoragePath());
        } catch (RuntimeException) {
            // The row survived its file, after a restore most often.
            throw new NotFoundHttpException('This photograph is no longer on disk.');
        }

        $response = new BinaryFileResponse($path, public: false, autoEtag: true);
        $response->headers->set('Content-Type', 'image/jpeg');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->isNotModified($request);

        return $response;
    }
}
