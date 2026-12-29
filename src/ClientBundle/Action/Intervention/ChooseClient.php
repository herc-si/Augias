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
use Augias\ClientBundle\Form\ClientAutocompleteType;
use Augias\ClientBundle\Repository\ClientRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "New intervention" from anywhere: at which client, then its form, whose
 * quotes and invoices are that client's.
 */
final class ChooseClient extends AbstractController
{
    public function __construct(
        private readonly ClientRepository $clients,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        // Not validated: that would go through the whole client, and refuse one
        // whose record is incomplete, such as a business without its SIRET.
        $form = $this->createFormBuilder(options: ['validation_groups' => false])
            ->add('client', ClientAutocompleteType::class, [
                'label' => 'client.intervention.grid.client',
                'placeholder' => 'client.intervention.choose_client',
            ])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $client = $form->get('client')->getData();

            if ($client instanceof Client) {
                return $this->redirectToRoute('_clients_intervention_add', ['id' => $client->getId()]);
            }

            $form->get('client')->addError(new FormError($this->translator->trans('client.intervention.choose_client')));
        }

        // Nothing to choose between.
        $active = $this->clients->findBy(['isClient' => true, 'archived' => null], limit: 2);

        if (1 === \count($active)) {
            return $this->redirectToRoute('_clients_intervention_add', ['id' => $active[0]->getId()]);
        }

        return $this->render('@AugiasClient/Intervention/choose_client.html.twig', [
            'form' => $form,
            'hasClients' => $active !== [],
        ]);
    }
}
