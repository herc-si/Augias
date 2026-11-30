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

namespace Augias\ClientBundle\Action;

use Augias\ClientBundle\Registry\Towns;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The towns a French postcode serves, for an address form to offer the city
 * once the postcode is typed (Rémi, 30/11/2026). Read from the list kept with
 * the application: nothing typed leaves the server.
 *
 * @see \Augias\ClientBundle\Tests\Action\TownsOfPostcodeTest
 */
final readonly class TownsOfPostcode
{
    public function __construct(
        private Towns $towns,
    ) {
    }

    public function __invoke(string $postcode): JsonResponse
    {
        $response = new JsonResponse($this->towns->townsOf($postcode));
        // The same for everyone, and it changes once a year at most.
        $response->setPrivate();
        $response->setMaxAge(86400);

        return $response;
    }
}
