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
use Augias\CoreBundle\Billing\DefaultLineTax;
use Augias\CoreBundle\Billing\DefaultSupplyType;
use Augias\InvoiceBundle\Deposit\DepositBilling;
use Augias\InvoiceBundle\DTO\InvoiceFormDTO;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceClientMode;
use Augias\InvoiceBundle\Form\Type\InvoiceType;
use Augias\InvoiceBundle\Manager\InvoiceFormManager;
use Augias\InvoiceBundle\Manager\InvoiceManager;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\SaasBundle\Feature\Feature;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Invoice" on an intervention: the invoice form, filled with the accepted
 * quote it belongs to, or with its title and the day it was done. Nothing is
 * saved and no number is taken until the form is.
 */
final class Bill extends AbstractController
{
    public function __construct(
        private readonly InvoiceManager $invoiceManager,
        private readonly DepositBilling $deposits,
        private readonly InvoiceFormManager $formManager,
        private readonly InvoiceRepository $invoiceRepository,
        private readonly DefaultSupplyType $defaultSupplyType,
        private readonly DefaultLineTax $defaultLineTax,
        private readonly FeatureGate $featureGate,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(Intervention $intervention): Response
    {
        if ($intervention->getInvoice() instanceof Invoice) {
            $this->addFlash('warning', 'client.intervention.flash.already_billed');

            return $this->redirectToRoute('_invoices_view', ['id' => $intervention->getInvoice()->getId()]);
        }

        if (! $this->featureGate->canUse(
            Feature::InvoicesPerMonth->value,
            $this->invoiceRepository->countCreatedInMonth($this->clock->now()),
        )) {
            return $this->render('@AugiasInvoice/Default/invoice_gated.html.twig');
        }

        $quote = $this->billableQuote($intervention);
        $dto = $quote instanceof Quote ? $this->fromQuote($quote) : $this->fromIntervention($intervention);
        $dto->clientMode = InvoiceClientMode::Existing;

        return $this->render('@AugiasInvoice/Default/create.html.twig', [
            'dto' => $dto,
            'form' => $this->createForm(InvoiceType::class, $dto, ['currency' => $intervention->getClient()->getCurrency()]),
            'recurring' => false,
            'fromQuote' => $quote,
            'fromIntervention' => $intervention,
        ]);
    }

    /**
     * Its quote, once accepted and while no invoice was made from it.
     */
    private function billableQuote(Intervention $intervention): ?Quote
    {
        $quote = $intervention->getQuote();

        return $quote instanceof Quote && QuoteStatus::Accepted === $quote->getStatus() && ! $quote->getInvoice() instanceof Invoice
            ? $quote
            : null;
    }

    private function fromQuote(Quote $quote): InvoiceFormDTO
    {
        $invoice = $this->invoiceManager->draftFromQuote($quote);
        $this->deposits->deduct($quote, $invoice);

        return $this->formManager->createDTOFromInvoice($invoice);
    }

    private function fromIntervention(Intervention $intervention): InvoiceFormDTO
    {
        $dto = new InvoiceFormDTO();
        $dto->client = $intervention->getClient();
        $dto->invoiceDate = CarbonImmutable::instance($this->clock->now());
        $dto->deliveryDate = $intervention->getDate();
        // The price is what is left to say.
        $dto->lines->add($this->defaultLineTax->open(
            new Line()
                ->setSupplyType(($this->defaultSupplyType)())
                ->setDescription($intervention->getTitle()),
            $intervention->getClient(),
        ));

        return $dto;
    }
}
