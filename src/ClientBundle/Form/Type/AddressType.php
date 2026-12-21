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

namespace Augias\ClientBundle\Form\Type;

use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Form\CityOfPostcode;
use Augias\ClientBundle\Registry\Towns;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Uid\Ulid;

/**
 * @see \Augias\ClientBundle\Tests\Form\Type\AddressTypeTest
 * @extends AbstractType<array{street1: mixed, street2: mixed, city: mixed, state: mixed, zip: mixed, country: mixed}>
 */
class AddressType extends AbstractType
{
    /**
     * A new address starts in France: the service is made for French
     * businesses, and the country left blank was the usual case (recette du
     * 21/12/2026). It stays a choice.
     */
    public const string DEFAULT_COUNTRY = 'FR';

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

        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $address = $event->getData();

            if ($address instanceof Address && ! $address->getId() instanceof Ulid && null === $address->getCountry()) {
                $address->setCountry(self::DEFAULT_COUNTRY);
            } elseif (null === $address && Address::class === $event->getForm()->getConfig()->getDataClass()) {
                $event->setData(new Address()->setCountry(self::DEFAULT_COUNTRY));
            }
        });
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'address';
    }
}
