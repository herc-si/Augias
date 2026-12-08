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

namespace Augias\TaxBundle\Form\Type;

use Augias\TaxBundle\Entity\TaxIdentifier;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use function array_combine;
use function in_array;

/**
 * @extends AbstractType<TaxIdentifier>
 */
final class TaxIdentifierType extends AbstractType
{
    /**
     * @var list<string>
     */
    /**
     * "Adresse électronique" is where e-invoices — and the answers to them —
     * are delivered, when it is not simply the SIREN: an address with a
     * suffix, one per establishment or per department.
     */
    public const array PRESET_LABELS = ['SIRET', 'SIREN', 'TVA intracommunautaire', 'Adresse électronique', 'RCS', 'Code APE/NAF', 'Autre'];

    public const string SIRET = 'SIRET';

    public const string SIREN = 'SIREN';

    public const string VAT_NUMBER = 'TVA intracommunautaire';

    /** Where e-invoices, and the answers to them, are delivered. */
    public const string ELECTRONIC_ADDRESS = 'Adresse électronique';

    /**
     * The three identifiers every French business has, which the company and
     * client forms ask for in fields of their own rather than in the list —
     * where they had to be picked from a dropdown to be given at all.
     *
     * @var list<string>
     */
    public const array PROMINENT_LABELS = [self::SIRET, self::SIREN, self::VAT_NUMBER];

    /**
     * What is left for the list once those three have fields of their own.
     *
     * @var list<string>
     */
    public const array OTHER_LABELS = [self::ELECTRONIC_ADDRESS, 'RCS', 'Code APE/NAF', 'Autre'];

    /**
     * The label of a number read somewhere without one.
     */
    public static function labelFor(string $value): string
    {
        $value = (string) preg_replace('/[^0-9A-Za-z]+/', '', $value);

        return match (true) {
            1 === preg_match('/^\d{14}$/', $value) => self::SIRET,
            1 === preg_match('/^\d{9}$/', $value) => self::SIREN,
            1 === preg_match('/^[A-Za-z]{2}[0-9A-Za-z]{2,13}$/', $value) => self::VAT_NUMBER,
            default => 'Autre',
        };
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->addLabel($builder, $options['labels']);

        // A label the list does not have, given through the API for one, is a
        // choice of its own: the browser would select the first one instead,
        // and saving the form would store it.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($options): void {
            $label = $event->getData()?->getLabel();

            if (null !== $label && '' !== $label && ! in_array($label, $options['labels'], true)) {
                $this->addLabel($event->getForm(), [...$options['labels'], $label]);
            }
        });

        $builder->add('value', TextType::class, [
                'label' => 'form.field.value',
            'required' => true,
        ]);

        $builder->add('primary', CheckboxType::class, [
                'label' => 'form.field.primary',
            'required' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TaxIdentifier::class,
            'labels' => self::PRESET_LABELS,
        ]);
        $resolver->setAllowedTypes('labels', 'string[]');
    }

    /**
     * @param FormBuilderInterface<TaxIdentifier|null>|FormInterface<TaxIdentifier|null> $form
     * @param non-empty-list<string> $labels
     */
    private function addLabel(FormBuilderInterface | FormInterface $form, array $labels): void
    {
        $form->add('label', ChoiceType::class, [
            'choices' => array_combine($labels, $labels),
            'required' => true,
            'empty_data' => $labels[0],
            'placeholder' => false,
        ]);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'tax_identifier';
    }
}
