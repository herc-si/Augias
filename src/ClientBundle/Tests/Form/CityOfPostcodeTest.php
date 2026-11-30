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

namespace Augias\ClientBundle\Tests\Form;

use Augias\ClientBundle\Form\CityOfPostcode;
use Augias\ClientBundle\Form\Type\AddressType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

#[CoversClass(CityOfPostcode::class)]
final class CityOfPostcodeTest extends TestCase
{
    private FormFactoryInterface $factory;

    protected function setUp(): void
    {
        $this->factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }

    /**
     * @return iterable<string, array{array<string, string>, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'one of its towns' => [['zip' => '59650', 'city' => "Villeneuve-d'Ascq"], true];
        yield 'as the register writes it' => [['zip' => '59650', 'city' => 'VILLENEUVE D ASCQ'], true];
        yield 'one of several' => [['zip' => '01400', 'city' => 'Châtillon-sur-Chalaronne'], true];
        yield 'another town' => [['zip' => '59650', 'city' => 'Lille'], false];
        yield 'a typo' => [['zip' => '75001', 'city' => 'Pari'], false];
        // A CEDEX postcode is not in the list: left to whoever typed it.
        yield 'a postcode the list does not know' => [['zip' => '92084', 'city' => 'Paris La Défense Cedex'], true];
        yield 'abroad' => [['zip' => '59650', 'city' => 'Bruxelles', 'country' => 'BE'], true];
        yield 'France, said so' => [['zip' => '59650', 'city' => 'Lille', 'country' => 'FR'], false];
        yield 'no city yet' => [['zip' => '59650', 'city' => ''], true];
    }

    /**
     * @param array<string, string> $address
     */
    #[DataProvider('addresses')]
    public function testTheCityIsOneOfThePostcodesTowns(array $address, bool $valid): void
    {
        $form = $this->factory->create(AddressType::class);
        $form->submit($address + ['street1' => '1 rue de la Paix']);

        self::assertSame($valid, $form->isValid(), (string) $form->getErrors(true));

        if (! $valid) {
            $error = $form->get('city')->getErrors()[0];
            self::assertInstanceOf(FormError::class, $error);
            self::assertSame(CityOfPostcode::MESSAGE, $error->getMessageTemplate());
        }
    }

    /**
     * Saved before with a city the list does not have: editing something
     * else does not ask for the address to be put right first.
     */
    public function testAnAddressSavedBeforeIsLeftAsItWasUntilChanged(): void
    {
        $saved = ['street1' => '1 rue de la Paix', 'zip' => '59650', 'city' => 'Lille'];

        $form = $this->factory->create(AddressType::class, $saved);
        $form->submit(['street1' => '2 rue de la Paix'] + $saved);
        self::assertTrue($form->isValid());

        $form = $this->factory->create(AddressType::class, $saved);
        $form->submit(['zip' => '59100'] + $saved);
        self::assertFalse($form->isValid());
    }
}
