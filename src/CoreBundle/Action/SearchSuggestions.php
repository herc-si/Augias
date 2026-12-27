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

namespace Augias\CoreBundle\Action;

use Augias\ClientBundle\Repository\ClientRepository;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Doctrine\NotArchived;
use Augias\CoreBundle\Search\SearchText;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;

/**
 * @see \Augias\CoreBundle\Tests\Action\SearchSuggestionsTest
 */
#[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
final readonly class SearchSuggestions
{
    public function __construct(
        private ClientRepository $clientRepository,
        private CompanySelector $companySelector,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $qualifier = (string) $request->query->get('qualifier', '');
        $partial = (string) $request->query->get('q', '');

        if (! $this->companySelector->getCompany() instanceof Ulid) {
            return new JsonResponse([]);
        }

        $values = match ($qualifier) {
            'client' => NotArchived::in(
                $this->clientRepository->createQueryBuilder('c')
                    ->select('c.name')
                    ->where("SEARCHABLE(c.name) LIKE :partial ESCAPE '!'"),
                'c',
            )
                ->setParameter('partial', SearchText::contains($partial))
                ->setMaxResults(10)
                ->getQuery()
                ->getSingleColumnResult(),
            default => [],
        };

        return new JsonResponse($values);
    }
}
