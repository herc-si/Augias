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

namespace Augias\ClientBundle\Form\Type;

use Augias\CatalogBundle\Entity\Product;
use Augias\CatalogBundle\Repository\ProductRepository;
use Augias\ClientBundle\Entity\InterventionSupply;
use Augias\CoreBundle\Form\Transformer\QuantityTransformer;
use Augias\CoreBundle\Form\Type\QuantityUnitType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Uid\Ulid;
use function is_string;

/**
 * One line of what was used. The product is chosen above the lines, which it
 * fills in; its description can then be changed.
 *
 * @extends AbstractType<InterventionSupply>
 */
final class InterventionSupplyType extends AbstractType
{
    public function __construct(
        private readonly ProductRepository $products,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $hidden = ['class' => 'visually-hidden'];

        $builder
            ->add('product', HiddenType::class, ['required' => false])
            ->add('description', TextType::class, [
                'label' => 'client.intervention.supply.description',
                'label_attr' => $hidden,
                'attr' => ['maxlength' => 255, 'placeholder' => 'client.intervention.supply.description'],
            ])
            ->add('qty', NumberType::class, [
                'label' => 'form.field.qty',
                'label_attr' => $hidden,
                'attr' => ['inputmode' => 'decimal'],
            ])
            ->add('unit', QuantityUnitType::class, [
                'label_attr' => $hidden,
                'attr' => ['class' => ''],
            ]);

        // As on an invoice line: a quantity never goes through a float.
        $builder->get('qty')
            ->resetViewTransformers()
            ->addViewTransformer(new QuantityTransformer());

        // Another company's is not found, and one gone from the catalogue is
        // no longer tied: the line keeps its description either way.
        $builder->get('product')->addModelTransformer(new CallbackTransformer(
            static fn (?Product $product): string => (string) $product?->getId(),
            fn (mixed $id): ?Product => is_string($id) && Ulid::isValid($id)
                ? $this->products->findOneBy(['id' => Ulid::fromString($id)])
                : null,
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => InterventionSupply::class,
            // Said beside the quantity, not above the whole form.
            'error_mapping' => ['qtyValid' => 'qty'],
        ]);
    }
}
