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

namespace Augias\CoreBundle\Billing;

use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Entity\LineInterface;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Augias\TaxBundle\Entity\LineTax;
use Augias\TaxBundle\Entity\Tax;
use Augias\TaxBundle\Enum\TaxCategory;
use Augias\TaxBundle\Repository\TaxRepository;
use Augias\TaxBundle\Service\TaxAvailability;

/**
 * The VAT a new line opens with. A company that charges VAT had to add the tax
 * to each line itself: forgotten, a final invoice left without VAT and nothing
 * said so (recette du 22/12/2026).
 *
 * The normal rate, which is the highest of the company's own: it is what
 * applies unless a text says otherwise. A business abroad gets none, since it
 * accounts for the VAT itself.
 *
 * @see \Augias\InvoiceBundle\Tests\Functional\DefaultLineTaxTest
 */
final readonly class DefaultLineTax
{
    public function __construct(
        private TaxAvailability $availability,
        private TaxRepository $taxes,
        private ForeignSaleBuilder $foreignSales,
    ) {
    }

    public function forClient(?Client $client): ?Tax
    {
        if (! $this->applies($client)) {
            return null;
        }

        $normal = null;

        foreach ($this->taxes->findBy(['category' => TaxCategory::Standard]) as $tax) {
            if ($tax->getType() === Tax::TYPE_FLAT_RATE || $tax->isCompound()) {
                continue;
            }

            if (! $normal instanceof Tax || $tax->getRate() > $normal->getRate()) {
                $normal = $tax;
            }
        }

        return $normal;
    }

    /**
     * The rate is chosen, not frozen: the form takes the snapshot of the one
     * it is submitted with, and would keep this one's otherwise.
     *
     * @template T of LineInterface
     * @param T $line
     * @return T
     */
    public function open(LineInterface $line, ?Client $client): LineInterface
    {
        $tax = $this->forClient($client);

        if ($tax instanceof Tax) {
            $line->addTax(new LineTax()->setTax($tax));
        }

        return $line;
    }

    /**
     * How many lines would leave without VAT though the company charges it.
     * Notes and disbursements carry none; a line at a zero or exempt rate says
     * why, and is not counted.
     *
     * @param iterable<LineInterface> $lines
     */
    public function countUntaxed(iterable $lines, ?Client $client): int
    {
        if (! $this->applies($client)) {
            return 0;
        }

        $untaxed = 0;

        foreach ($lines as $line) {
            if ($line->isNote() || $line->isDisbursement()) {
                continue;
            }

            foreach ($line->getTaxes() as $lineTax) {
                if ($lineTax->getTax() instanceof Tax || '' !== (string) $lineTax->getNameSnapshot()) {
                    continue 2;
                }
            }

            ++$untaxed;
        }

        return $untaxed;
    }

    private function applies(?Client $client): bool
    {
        return $this->availability->isOffered() && ! $this->foreignSales->isBusinessAbroad($client);
    }
}
