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

use Augias\ClientBundle\Form\CityOfPostcode;
use Augias\ClientBundle\Registry\Towns;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @see \Augias\ClientBundle\Tests\Form\Type\AddressTypeTest
 * @extends AbstractType<array{street1: mixed, street2: mixed, city: mixed, state: mixed, zip: mixed, country: mixed}>
 */
class AddressType extends AbstractType
{
    public function __construct(
        private readonly Towns $towns = new Towns(),
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('street1', null, ['label' => 'client.address.street1']);
        $builder->add('street2', null, ['label' => 'client.address.street2']);
        $builder->add('city', null, [
            'label' => 'client.address.city',
            'constraints' => [CityOfPostcode::constraint($builder, $this->towns)],
        ]);
        $builder->add('state', null, ['label' => 'client.address.state']);
        $builder->add('zip', null, ['label' => 'client.address.zip']);
        $builder->add(
            'country',
            CountryType::class,
            [
                'label' => 'client.address.country.label',
                'placeholder' => 'client.address.country.select',
                'required' => false,
            ]
        );
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'address';
    }
}
