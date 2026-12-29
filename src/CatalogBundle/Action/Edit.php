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
use Augias\CatalogBundle\Form\Type\ProductFormType;
use Augias\CatalogBundle\Repository\ProductRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\RouterInterface;
use function assert;

final readonly class Edit
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private RouterInterface $router,
        private ManagerRegistry $doctrine,
        private ProductRepository $products,
    ) {
    }

    /**
     * @return array{form: FormView, product: Product}|Response
     */
    #[Template('@AugiasCatalog/Default/form.html.twig')]
    public function __invoke(Request $request, Product $product): array | Response
    {
        $form = $this->formFactory->create(ProductFormType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->doctrine->getManager()->flush();

            if ($product->isTimeSpent()) {
                $this->products->keepOnlyForTimeSpent($product);
            }

            $session = $request->getSession();
            assert($session instanceof Session);
            $session->getFlashBag()->add('success', 'catalog.action.updated');

            return new RedirectResponse($this->router->generate('_catalog_index'));
        }

        return ['form' => $form->createView(), 'product' => $product];
    }
}
