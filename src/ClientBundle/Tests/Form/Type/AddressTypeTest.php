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

namespace Augias\ClientBundle\Tests\Form\Type;

use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Form\Type\AddressType;
use Augias\CoreBundle\Tests\FormTestCase;
use Faker\Factory;

final class AddressTypeTest extends FormTestCase
{
    public function testSubmit(): void
    {
        $faker = Factory::create();

        $street1 = $faker->buildingNumber() . ' ' . $faker->streetName();
        $street2 = $faker->randomNumber(2) . ' ' . $faker->streetName() . ' ' . $faker->streetSuffix();
        $city = $faker->city();
        $postcode = $faker->postcode();
        $countryCode = $faker->countryCode();

        $formData = [
            'street1' => $street1,
            'street2' => $street2,
            'city' => $city,
            'state' => $city,
            'zip' => $postcode,
            'country' => $countryCode,
        ];

        $entity = new Address()
            ->setStreet1($street1)
            ->setStreet2($street2)
            ->setCity($city)
            ->setState($city)
            ->setZip($postcode)
            ->setCountry($countryCode);

        $this->assertFormData(AddressType::class, $formData, $entity);
    }

    /**
     * A new address starts in France; one that names its country keeps it
     * (recette du 21/12/2026).
     */
    public function testANewAddressStartsInFrance(): void
    {
        $form = $this->factory->create(AddressType::class, new Address(), ['data_class' => Address::class]);
        self::assertSame('FR', $form->get('country')->getViewData());

        $added = $this->factory->create(AddressType::class, null, ['data_class' => Address::class]);
        self::assertSame('FR', $added->get('country')->getViewData());

        $belgian = $this->factory->create(AddressType::class, new Address()->setCountry('BE'), ['data_class' => Address::class]);
        self::assertSame('BE', $belgian->get('country')->getViewData());
    }
}
