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

namespace Augias\BillBundle\Import;

/**
 * Where a supplier's invoice says it comes from.
 */
final readonly class SellerAddress
{
    public function __construct(
        public ?string $street1,
        public ?string $street2,
        public ?string $zip,
        public ?string $city,
        public ?string $state,
        /** ISO 3166-1 alpha-2. */
        public ?string $country,
    ) {
    }

    /**
     * A country or a state on its own is not an address.
     */
    public function isUsable(): bool
    {
        return null !== $this->street1 || null !== $this->city;
    }
}
