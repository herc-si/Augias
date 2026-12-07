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

namespace Augias\PaymentBundle\Form\Methods;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<array{client_id: string, client_secret: string, sandbox: bool}>
 */
class PayPalCheckout extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(
            'client_id',
            TextType::class,
            [
                'label' => 'payment.gateway.field.paypal.client_id.label',
                'help' => 'payment.gateway.field.paypal.client_id.help',
                'attr' => ['autocomplete' => 'off'],
                'constraints' => new NotBlank(),
            ]
        );

        $builder->add(
            'client_secret',
            PasswordType::class,
            [
                'label' => 'payment.gateway.field.paypal.client_secret.label',
                'help' => 'payment.gateway.field.paypal.client_secret.help',
                'attr' => ['autocomplete' => 'off'],
                'constraints' => new NotBlank(),
                'always_empty' => false,
            ]
        );

        $builder->add(
            'sandbox',
            CheckboxType::class,
            [
                'label' => 'payment.gateway.field.sandbox.label',
                'help' => 'payment.gateway.field.sandbox.help',
                'label_attr' => ['class' => 'switch-custom'],
                'required' => false,
            ]
        );
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'paypal_checkout';
    }
}
