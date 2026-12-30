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
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Form\Type\InterventionType;
use Augias\ClientBundle\Intervention\InterventionFormHandler;
use Augias\ClientBundle\Intervention\PhotoRoom;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;
use function explode;
use function mb_substr;
use function trim;

/**
 * With `?invoice=`, the work an invoice already bills, to put photographs to
 * it after the event: tied to that invoice, and back to it once saved.
 */
final class Add extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InterventionFormHandler $handler,
        private readonly ProductRepository $products,
        private readonly PhotoRoom $photoRoom,
        private readonly ClockInterface $clock,
        private readonly InvoiceRepository $invoices,
    ) {
    }

    public function __invoke(Client $client, Request $request): Response
    {
        $intervention = new Intervention()
            ->setClient($client)
            ->setDate(new DateTimeImmutable($this->clock->now()->format('Y-m-d')));
        $intervention->setCompany($client->getCompany());
        $invoice = $this->invoice($request, $client);

        if ($invoice instanceof Invoice) {
            $this->describe($intervention, $invoice);
        }

        $form = $this->createForm(InterventionType::class, $intervention, ['client' => $client]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->handler->apply($form, $intervention)) {
            $this->entityManager->persist($intervention);
            $this->entityManager->flush();
            $this->addFlash('success', 'client.intervention.flash.created');

            return $invoice instanceof Invoice
                ? $this->redirectToRoute('_invoices_view', ['id' => $invoice->getId()])
                : $this->redirectToRoute('_clients_intervention_view', ['id' => $intervention->getId()]);
        }

        return $this->render('@AugiasClient/Intervention/form.html.twig', [
            'form' => $form,
            'client' => $client,
            'intervention' => null,
            'timeSpent' => $this->products->findForTimeSpent(),
            'products' => $this->products->findActiveForPicker(),
            'photoUsage' => $this->photoRoom->of($client->getCompany()),
            'back' => $invoice,
        ]);
    }

    /**
     * This client's only: another's would show its work here.
     */
    private function invoice(Request $request, Client $client): ?Invoice
    {
        $id = $request->query->getString('invoice');

        if (! Ulid::isValid($id)) {
            return null;
        }

        $invoice = $this->invoices->find(Ulid::fromString($id));

        return $invoice instanceof Invoice && $invoice->getClient() === $client ? $invoice : null;
    }

    private function describe(Intervention $intervention, Invoice $invoice): void
    {
        $line = $invoice->getLines()->first();
        $title = (string) $invoice->getSubject();

        if ($title === '' && $line instanceof Line) {
            $title = (string) $line->getDescription();
        }

        $day = $invoice->getDeliveryDate() ?? $invoice->getInvoiceDate();

        $intervention
            ->setInvoice($invoice)
            ->setQuote($invoice->getQuote())
            ->setTitle(mb_substr(trim(explode("\n", $title)[0]), 0, 125))
            ->setDate(DateTimeImmutable::createFromInterface($day));
    }
}
