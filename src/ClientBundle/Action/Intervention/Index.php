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

use Augias\ClientBundle\Repository\InterventionRepository;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\HttpFoundation\Request;

/**
 * Every client's interventions; opens on those left to invoice.
 */
final readonly class Index
{
    public function __construct(
        private InterventionRepository $interventions,
    ) {
    }

    /**
     * @return array{all: bool, toBill: int, total: int}
     */
    #[Template('@AugiasClient/Intervention/index.html.twig')]
    public function __invoke(Request $request): array
    {
        return [
            'all' => $request->query->getBoolean('all'),
            'toBill' => $this->interventions->count(['invoice' => null]),
            'total' => $this->interventions->count(),
        ];
    }
}
