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

namespace Augias\CoreBundle\Form\Type;

use Augias\CoreBundle\Templates\BillingTemplateRegistry;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use function array_flip;
use function array_merge;
use function array_search;

/**
 * Design-template picker for the settings page. Choices come straight from
 * the {@see BillingTemplateRegistry} filesystem scan, so newly shipped
 * templates appear automatically. Rendered as a card gallery with live
 * previews by the `invoice_template_widget` block in the settings form theme.
 *
 * @extends AbstractType<mixed>
 * @see \Augias\CoreBundle\Tests\Form\Type\InvoiceTemplateTypeTest
 */
final class InvoiceTemplateType extends AbstractType
{
    public function __construct(
        private readonly BillingTemplateRegistry $registry,
    ) {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Nothing chosen yet, or the old built-in "default" that the house
        // design replaced: either way the house design is what is used, so
        // it is the one shown selected.
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (mixed $value): mixed => null === $value || '' === $value || BillingTemplateRegistry::DEFAULT_SLUG === $value
                ? BillingTemplateRegistry::HOUSE_SLUG
                : $value,
            static fn (mixed $value): mixed => $value,
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $choices = array_flip($this->registry->getChoices());
        $house = array_search(BillingTemplateRegistry::HOUSE_SLUG, $choices, true);

        // The house design first: it is the default.
        if (false !== $house) {
            unset($choices[$house]);
            $choices = array_merge(['Augias' => BillingTemplateRegistry::HOUSE_SLUG], $choices);
        }

        $resolver->setDefaults([
            'choices' => $choices,
            'expanded' => true,
            'multiple' => false,
            // The settings form marks every field as not required, which would
            // make the expanded choice grow an empty placeholder radio — and
            // the picker widget can't build a preview URL for an empty slug.
            // There is no "no selection" state: the house design is a
            // regular choice, and the default.
            'placeholder' => false,
            'empty_data' => BillingTemplateRegistry::HOUSE_SLUG,
            'translation_domain' => false,
            'choice_translation_domain' => false,
        ]);
    }

    #[Override]
    public function getParent(): string
    {
        return ChoiceType::class;
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'invoice_template';
    }
}
