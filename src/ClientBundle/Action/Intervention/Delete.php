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

use Augias\ClientBundle\Entity\Intervention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * With its photographs. The invoice it was billed on, if any, stays as it is.
 */
final class Delete extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(Intervention $intervention, Request $request): Response
    {
        if (! $this->isCsrfTokenValid('delete_intervention' . $intervention->getId(), $request->request->getString('_token'))) {
            $this->addFlash('danger', 'client.intervention.flash.invalid_token');

            return $this->redirectToRoute('_clients_intervention_view', ['id' => $intervention->getId()]);
        }

        $client = $intervention->getClient()->getId();

        $this->entityManager->remove($intervention);
        $this->entityManager->flush();
        $this->addFlash('success', 'client.intervention.flash.deleted');

        return $this->redirectToRoute('_clients_view', ['id' => $client, 'tab' => 'interventions']);
    }
}
