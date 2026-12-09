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

namespace Augias\ClientBundle\Registry;

/**
 * A French company as the official register gives it: enough to fill in a
 * client or a supplier.
 */
final readonly class RegistryCompany
{
    /**
     * @param string|null $name null for an individual entrepreneur who asked
     *                          not to be listed: the register does not give it
     * @param string|null $establishmentCity the town of the establishment the
     *                                       search found, when not the head office's
     * @param bool        $headOffice        false for an establishment asked for by its SIRET
     * @param string|null $category          PME, ETI or GE: the size the State gives the company,
     *                                       which sets when e-reporting becomes compulsory for it
     */
    public function __construct(
        public ?string $name,
        public string $siren,
        public ?string $siret,
        public ?string $street1,
        public ?string $street2,
        public ?string $zip,
        public ?string $city,
        public bool $active,
        public ?string $establishmentCity = null,
        public bool $headOffice = true,
        public ?string $category = null,
    ) {
    }

    /**
     * The intra-community VAT number, which the register does not give but
     * every French company's SIREN decides: FR, a two-digit key, the SIREN.
     */
    public function vatNumber(): string
    {
        $key = (12 + 3 * ((int) $this->siren % 97)) % 97;

        return sprintf('FR%02d%s', $key, $this->siren);
    }
}
