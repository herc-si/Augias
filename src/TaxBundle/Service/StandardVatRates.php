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

namespace Augias\TaxBundle\Service;

use Augias\TaxBundle\Entity\Tax;
use Augias\TaxBundle\Enum\TaxCategory;
use Augias\TaxBundle\Repository\TaxRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The French VAT rates, given to a company that charges VAT and has none.
 *
 * A company that said "I charge VAT" when it signed up had no rate at all, so
 * the tax field never showed and its first invoice to a business left without
 * VAT, already numbered (recette, 21/12/2026). Nothing is added once it has a
 * rate of its own: they are its to keep, rename or remove.
 *
 * @see \Augias\TaxBundle\Tests\Service\StandardVatRatesTest
 */
final readonly class StandardVatRates
{
    /**
     * Article 278 and following of the CGI, mainland France.
     *
     * @var array<string, float>
     */
    public const array RATES = [
        'TVA 20 %' => 20.0,
        'TVA 10 %' => 10.0,
        'TVA 5,5 %' => 5.5,
        'TVA 2,1 %' => 2.1,
    ];

    public function __construct(
        private TaxRepository $taxes,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * For the selected company; true when the rates were added.
     */
    public function provideIfNone(): bool
    {
        if ($this->taxes->taxRatesConfigured()) {
            return false;
        }

        foreach (self::RATES as $name => $rate) {
            $this->entityManager->persist(
                new Tax()
                    ->setName($name)
                    ->setRate($rate)
                    ->setType(Tax::TYPE_EXCLUSIVE)
                    ->setCategory(TaxCategory::Standard),
            );
        }

        $this->entityManager->flush();

        return true;
    }
}
