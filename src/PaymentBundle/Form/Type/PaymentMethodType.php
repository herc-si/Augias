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

namespace Augias\PaymentBundle\Form\Type;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @see \Augias\PaymentBundle\Tests\Form\Type\PaymentMethodTypeTest
 * @extends AbstractType<array{name: mixed, enabled: bool, config: mixed}>
 */
class PaymentMethodType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(
            'name',
            null,
            [
                'label' => 'payment.gateway.field.name.label',
                'help' => 'payment.gateway.field.name.help',
                'attr' => ['placeholder' => 'payment.gateway.field.name.placeholder'],
            ]
        );

        $builder->add(
            'enabled',
            CheckboxType::class,
            [
                'required' => false,
                'label' => 'payment.gateway.field.enabled.label',
                'help' => 'payment.gateway.field.enabled.help',
                'label_attr' => ['class' => 'switch-custom'],
            ]
        );

        if (null !== $options['config']) {
            $builder->add('config', $options['config']);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['config']);
        $resolver->setAllowedTypes('config', ['string', 'null']);

        $resolver->setDefaults(
            [
                'validation_groups' => function (FormInterface $form): bool | string {
                    // If the method is disabled, don't use any constraints
                    if (false === $form->get('enabled')->getData()) {
                        return false;
                    }

                    // Otherwise, use the default validation group
                    return 'Default';
                },
            ]
        );
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'payment_methods';
    }
}
