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

namespace Augias\InvoiceBundle\Form\Type;

use Augias\CoreBundle\Form\LineOrderFields;
use Augias\CoreBundle\Form\Transformer\QuantityTransformer;
use Augias\CoreBundle\Form\Type\QuantityUnitType;
use Augias\CoreBundle\Form\Type\SupplyTypeType;
use Augias\InvoiceBundle\Entity\Line;
use Augias\TaxBundle\Form\Type\LineTaxType;
use Augias\TaxBundle\Service\TaxAvailability;
use Money\Currency;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\UX\LiveComponent\Form\Type\LiveCollectionType;

/**
 * @see \Augias\InvoiceBundle\Tests\Form\Type\ItemTypeTest
 * @extends AbstractType<Line>
 */
class ItemType extends AbstractType
{
    public function __construct(
        private readonly TaxAvailability $taxAvailability
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(
            'description',
            TextareaType::class,
            [
                'label' => 'form.field.description',
                'attr' => [
                    'class' => 'input-medium invoice-item-name',
                ],
            ]
        );

        $builder->add(
            'price',
            MoneyType::class,
            [
                'label' => 'form.field.price',
                'attr' => [
                    'class' => 'input-small invoice-item-price',
                ],
                'currency' => $options['currency'],
            ]
        );

        $builder->add(
            'qty',
            NumberType::class,
            [
                'label' => 'form.field.qty',
                'empty_data' => '1',
                'attr' => [
                    'class' => 'input-mini invoice-item-qty',
                ],
            ]
        );

        // NumberType's own view transformer round-trips through a float, which would undo
        // the exact-decimal quantity the entity now holds.
        $builder->get('qty')
            ->resetViewTransformers()
            ->addViewTransformer(new QuantityTransformer());

        $builder->add('unit', QuantityUnitType::class);
        LineOrderFields::addToLine($builder);

        $builder->add(
            'disbursement',
            CheckboxType::class,
            [
                'label' => 'form.field.disbursement',
                'help' => 'form.field.disbursement.help',
                'required' => false,
                'attr' => [
                    'class' => 'invoice-item-disbursement',
                ],
            ]
        );

        // Goods or a service, with or without tax: it decides when VAT falls
        // due, and, in a micro-entreprise, which turnover a sale counts in —
        // hardware resold by an IT consultant is a sale of goods, declared
        // apart from the services (13/12/2026).
        $builder->add('supplyType', SupplyTypeType::class, ['expanded' => true]);

        if ($this->taxAvailability->isOffered()) {
            $builder->add(
                'taxes',
                LiveCollectionType::class,
                [
                    'entry_type' => LineTaxType::class,
                    'allow_add' => true,
                    'allow_delete' => true,
                    'required' => false,
                    'by_reference' => false,
                    'label' => false,
                    'attr' => [
                        'data-controller' => 'line-tax',
                    ],
                ]
            );
        }
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'invoice_item';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefault('data_class', Line::class)
            ->setRequired('currency')
            ->setAllowedTypes('currency', [Currency::class]);
    }
}
