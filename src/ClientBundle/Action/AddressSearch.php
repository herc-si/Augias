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

use Augias\ClientBundle\Registry\Addresses;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * French addresses matching what is typed in an address form, from the Base
 * Adresse Nationale (see Addresses).
 *
 * @see \Augias\ClientBundle\Tests\Action\AddressSearchTest
 */
final readonly class AddressSearch
{
    public function __construct(
        private Addresses $addresses,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $response = new JsonResponse($this->addresses->search((string) $request->query->get('q', '')));
        $response->setPrivate();
        $response->setMaxAge(3600);

        return $response;
    }
}
