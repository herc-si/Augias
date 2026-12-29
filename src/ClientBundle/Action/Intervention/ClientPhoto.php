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
use Augias\ClientBundle\Repository\InterventionPhotoRepository;
use Augias\CoreBundle\Company\PublicDocumentLocator;
use Augias\CoreBundle\Contracts\EmailVerificationGateInterface;
use Augias\InvoiceBundle\Entity\Invoice;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use function array_find;

/**
 * A photograph, seen from the client's copy of the invoice. The client is not
 * signed in: the invoice's uuid is what they hold, and it opens the photographs
 * of that invoice that were chosen for them, nothing else.
 */
final readonly class ClientPhoto
{
    public function __construct(
        private PublicDocumentLocator $documents,
        private EmailVerificationGateInterface $emailVerificationGate,
        private InterventionPhotoRepository $photos,
        private Photo $photo,
    ) {
    }

    public function __invoke(string $uuid, string $id, string $size, Request $request): Response
    {
        $invoice = $this->documents->find(Invoice::class, $uuid);

        if (! $invoice instanceof Invoice || $this->emailVerificationGate->isCompanyGated($invoice->getCompany())) {
            throw new NotFoundHttpException('No such document.');
        }

        $photo = array_find(
            $this->photos->shownOn($invoice),
            static fn (InterventionPhoto $shown): bool => (string) $shown->getId() === $id,
        );

        if (! $photo instanceof InterventionPhoto) {
            throw new NotFoundHttpException('No such document.');
        }

        return ($this->photo)($photo, $size, $request);
    }
}
