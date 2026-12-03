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
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<array{secret_key: string}>
 */
class StripeCheckout extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(
            'secret_key',
            PasswordType::class,
            [
                'label' => 'payment.gateway.field.stripe.secret_key.label',
                'help' => 'payment.gateway.field.stripe.secret_key.help',
                'attr' => ['placeholder' => 'sk_live_...', 'autocomplete' => 'off'],
                'constraints' => new NotBlank(),
                'always_empty' => false,
            ]
        );
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'stripe_checkout';
    }
}
