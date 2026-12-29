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
use Augias\CoreBundle\Enum\QuantityUnit;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function assert;

final readonly class Add
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private RouterInterface $router,
        private ManagerRegistry $doctrine,
        private ProductRepository $products,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array{form: FormView}|Response
     */
    #[Template('@AugiasCatalog/Default/form.html.twig')]
    public function __invoke(Request $request): array | Response
    {
        $product = new Product();

        // From the catalogue's « hourly rate » button: only the price is left.
        if ($request->query->getBoolean('time_spent')) {
            $product
                ->setName($this->translator->trans('catalog.time_spent.name'))
                ->setUnit(QuantityUnit::Hour)
                ->setTimeSpent(true);
        }

        $form = $this->formFactory->create(ProductFormType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->doctrine->getManager();
            $entityManager->persist($product);
            $entityManager->flush();

            if ($product->isTimeSpent()) {
                $this->products->keepOnlyForTimeSpent($product);
            }

            $session = $request->getSession();
            assert($session instanceof Session);
            $session->getFlashBag()->add('success', 'catalog.action.created');

            return new RedirectResponse($this->router->generate('_catalog_index'));
        }

        return ['form' => $form->createView()];
    }
}
