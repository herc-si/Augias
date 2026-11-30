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

namespace Augias\ClientBundle\Form;

use Augias\ClientBundle\Registry\Towns;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use function array_slice;
use function count;
use function implode;
use function is_scalar;
use function preg_match;
use function preg_replace;
use function trim;

/**
 * A French address's city is one of its postcode's towns (Rémi, 30/11/2026):
 * the form offers them once the postcode is typed (postcode-city controller),
 * and this says no to any other.
 *
 * Three cases are left alone: an address abroad, a postcode the list does not
 * know — a CEDEX one, mostly, which many businesses have — and an address
 * saved before whose postcode and city were not changed, so that editing a
 * client's e-mail does not ask for its address to be put right first.
 *
 * @see \Augias\ClientBundle\Tests\Form\CityOfPostcodeTest
 */
final class CityOfPostcode
{
    public const string MESSAGE = 'address.city_not_in_postcode';

    /**
     * Listens on an address form with `zip` and `city` fields (and maybe
     * `country`), and returns the constraint for its `city` field.
     *
     * @param FormBuilderInterface<mixed> $builder
     */
    public static function constraint(FormBuilderInterface $builder, Towns $towns): Callback
    {
        // What the address said before it was submitted; per form instance.
        $saved = ['zip' => '', 'city' => ''];

        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event) use (&$saved): void {
            $form = $event->getForm();
            $saved = ['zip' => self::text($form, 'zip'), 'city' => self::text($form, 'city')];
        });

        return new Callback(static function (mixed $value, ExecutionContextInterface $context) use (&$saved, $towns): void {
            $city = $context->getObject();
            $address = $city instanceof FormInterface ? $city->getParent() : null;

            if (! $address instanceof FormInterface || ! $address->has('zip')) {
                return;
            }

            if ($address->has('country')) {
                $country = self::text($address, 'country');

                if ($country !== '' && $country !== 'FR') {
                    return;
                }
            }

            $zip = self::text($address, 'zip');
            $name = trim(is_scalar($value) ? (string) $value : '');

            if ($name === '' || ($zip === $saved['zip'] && $name === $saved['city'])) {
                return;
            }

            $postcode = (string) preg_replace('/\s+/', '', $zip);
            $list = preg_match('/^\d{5}$/', $postcode) === 1 ? $towns->townsOf($postcode) : [];

            foreach ($list as $town) {
                if (Towns::normalise($town) === Towns::normalise($name)) {
                    return;
                }
            }

            if ($list === []) {
                return;
            }

            $context->buildViolation(self::MESSAGE)
                ->setParameter('%postcode%', $postcode)
                ->setParameter('%towns%', implode(', ', array_slice($list, 0, 5)) . (count($list) > 5 ? '…' : ''))
                ->addViolation();
        });
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private static function text(FormInterface $form, string $field): string
    {
        if (! $form->has($field)) {
            return '';
        }

        $data = $form->get($field)->getData();

        return trim(is_scalar($data) ? (string) $data : '');
    }
}
