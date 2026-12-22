<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\ElectronicInvoicingBundle\Onboarding;

/**
 * Who the company is, as the first step of the setup asks it. Mutable: it is
 * the data of that step's form.
 */
final class CompanyIdentity
{
    public function __construct(
        public ?string $siren = null,
        public ?string $siret = null,
        public ?string $vatNumber = null,
        public ?string $street1 = null,
        public ?string $street2 = null,
        public ?string $zip = null,
        public ?string $city = null,
        public bool $vatExempt = false,
        /** The name the State's register gives, when it was asked. */
        public ?string $registryName = null,
        /** PME, ETI or GE, as the register gives it, when it was asked. */
        public ?string $registryCategory = null,
        /**
         * The SIREN the register was asked about. The two fields above travel
         * in the form, and survive another SIREN typed after the look-up: they
         * only describe the company saved when this is its SIREN.
         */
        public ?string $registrySiren = null,
        /**
         * Whether Augias keeps the revenue book, compulsory for a
         * micro-entrepreneur: asked while no regime is set, null once one is.
         */
        public ?bool $revenueBook = null,
        /** Its main activity, an ActivityNature: the contribution rate depends on it. Asked with the revenue book. */
        public ?string $activity = null,
    ) {
    }
}
