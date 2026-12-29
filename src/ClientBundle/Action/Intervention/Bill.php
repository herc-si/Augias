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

use Augias\CatalogBundle\Entity\Product;
use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Entity\InterventionSupply;
use Augias\CoreBundle\Billing\DefaultLineTax;
use Augias\CoreBundle\Billing\DefaultSupplyType;
use Augias\CoreBundle\Billing\TotalCalculator;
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
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Entity\Tax;
use Augias\TaxBundle\Service\TaxAvailability;
use Brick\Math\BigInteger;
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
        private readonly TaxAvailability $taxAvailability,
        private readonly TotalCalculator $totalCalculator,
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

        if (! $intervention->getSupplies()->isEmpty()) {
            $dto->subject = $intervention->getTitle();

            foreach ($intervention->getSupplies() as $position => $supply) {
                $dto->lines->add($this->line($supply)->setPosition($position));
            }

            $this->openWithTotals($dto, $intervention);

            return $dto;
        }

        // The price is what is left to say.
        $dto->lines->add($this->defaultLineTax->open(
            new Line()
                ->setSupplyType(($this->defaultSupplyType)())
                ->setDescription($intervention->getTitle()),
            $intervention->getClient(),
        ));

        return $dto;
    }

    /**
     * What the summary reads when the form opens, before anything is changed.
     * Worked out on copies: the lines of the form keep their rate to be chosen,
     * and a total needs it settled.
     */
    private function openWithTotals(InvoiceFormDTO $dto, Intervention $intervention): void
    {
        $invoice = new Invoice()->setClient($intervention->getClient());

        foreach ($intervention->getSupplies() as $supply) {
            $line = $this->line($supply);

            foreach ($line->getTaxes() as $lineTax) {
                if ($lineTax->getTax() instanceof Tax) {
                    $lineTax->snapshotFrom($lineTax->getTax());
                }
            }

            $invoice->addLine($line);
        }

        $this->totalCalculator->calculateTotals($invoice);

        $dto->total = (string) $invoice->getTotal();
        $dto->baseTotal = (string) $invoice->getBaseTotal();
        $dto->tax = (string) $invoice->getTax();
    }

    /**
     * A product of the catalogue at its price of the day, with its VAT rate;
     * anything else is left to be priced.
     */
    private function line(InterventionSupply $supply): Line
    {
        $product = $supply->getProduct();
        $line = new Line()
            ->setSupplyType($product?->getType()->supplyType() ?? ($this->defaultSupplyType)())
            ->setDescription($supply->getDescription())
            ->setQty($supply->getQty())
            ->setUnit($supply->getUnit());

        // Sold by the metre, noted in pieces: its price is not this one's.
        if ($product instanceof Product && $product->getUnit() === $supply->getUnit()) {
            $line->setPrice($product->getSalePrice() ?? BigInteger::zero());
        }

        $tax = $product?->getTax();

        return $tax instanceof Tax && $this->taxAvailability->isOffered()
            ? $line->addTax(new LineTax()->setTax($tax))
            : $this->defaultLineTax->open($line, $supply->getIntervention()->getClient());
    }
}
