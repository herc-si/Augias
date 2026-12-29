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

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Form\Type\InterventionType;
use Augias\ClientBundle\Intervention\InterventionFormHandler;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class Add extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InterventionFormHandler $handler,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(Client $client, Request $request): Response
    {
        $intervention = new Intervention()
            ->setClient($client)
            ->setDate(new DateTimeImmutable($this->clock->now()->format('Y-m-d')));
        $intervention->setCompany($client->getCompany());

        $form = $this->createForm(InterventionType::class, $intervention, ['client' => $client]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->handler->apply($form, $intervention)) {
            $this->entityManager->persist($intervention);
            $this->entityManager->flush();
            $this->addFlash('success', 'client.intervention.flash.created');

            return $this->redirectToRoute('_clients_intervention_view', ['id' => $intervention->getId()]);
        }

        return $this->render('@AugiasClient/Intervention/form.html.twig', [
            'form' => $form,
            'client' => $client,
            'intervention' => null,
        ]);
    }
}
