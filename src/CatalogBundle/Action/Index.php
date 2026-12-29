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

namespace Augias\CatalogBundle\Action;

use Augias\CatalogBundle\Entity\Product;
use Augias\CatalogBundle\Repository\ProductRepository;
use Symfony\Bridge\Twig\Attribute\Template;

final readonly class Index
{
    public function __construct(
        private ProductRepository $products,
    ) {
    }

    /**
     * @return array{timeSpent: Product|null}
     */
    #[Template('@AugiasCatalog/Default/index.html.twig')]
    public function __invoke(): array
    {
        return ['timeSpent' => $this->products->findForTimeSpent()];
    }
}
