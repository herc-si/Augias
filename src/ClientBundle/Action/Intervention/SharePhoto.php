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
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows a photograph to the client, on the online page of their invoice, or
 * takes it back.
 */
final class SharePhoto extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(InterventionPhoto $photo, Request $request): Response
    {
        if ($this->isCsrfTokenValid('share_photo' . $photo->getId(), $request->request->getString('_token'))) {
            // What the button said, not the opposite of what is saved: pressed
            // twice, it must not take back what it has just shown.
            $photo->setClientVisible($request->request->getBoolean('visible'));
            $this->entityManager->flush();
        } else {
            $this->addFlash('error', 'client.intervention.flash.invalid_token');
        }

        return $this->redirectToRoute('_clients_intervention_view', [
            'id' => $photo->getIntervention()->getId(),
            '_fragment' => 'photo-' . $photo->getId(),
        ]);
    }
}
