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

namespace Augias\ClientBundle\Action\Intervention;

use Augias\CatalogBundle\Repository\ProductRepository;
use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Form\Type\InterventionType;
use Augias\ClientBundle\Intervention\InterventionFormHandler;
use Augias\ClientBundle\Intervention\PhotoRoom;
use Augias\InvoiceBundle\Entity\Invoice;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class Edit extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InterventionFormHandler $handler,
        private readonly ProductRepository $products,
        private readonly PhotoRoom $photoRoom,
    ) {
    }

    public function __invoke(Intervention $intervention, Request $request): Response
    {
        // Opened from the invoice it was billed on: back to it.
        $back = $request->query->getBoolean('from_invoice') ? $intervention->getInvoice() : null;
        $form = $this->createForm(InterventionType::class, $intervention, ['client' => $intervention->getClient()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->handler->apply($form, $intervention)) {
            $this->entityManager->flush();
            $this->addFlash('success', 'client.intervention.flash.updated');

            return $back instanceof Invoice
                ? $this->redirectToRoute('_invoices_view', ['id' => $back->getId()])
                : $this->redirectToRoute('_clients_intervention_view', ['id' => $intervention->getId()]);
        }

        return $this->render('@AugiasClient/Intervention/form.html.twig', [
            'form' => $form,
            'client' => $intervention->getClient(),
            'intervention' => $intervention,
            'timeSpent' => $this->products->findForTimeSpent(),
            'products' => $this->products->findActiveForPicker(),
            'photoUsage' => $this->photoRoom->of($intervention->getCompany()),
            'back' => $back,
        ]);
    }
}
