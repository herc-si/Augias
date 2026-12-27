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

use Augias\CoreBundle\Enum\CompanyWorkflow;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A plain string choice rather than an `EnumType`: settings are stored and
 * read back as strings.
 *
 * @extends AbstractType<string>
 */
final class CompanyWorkflowType extends AbstractType
{
    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'company.workflow.label',
            'choices' => CompanyWorkflow::choices(),
            'expanded' => true,
            // One is always ticked: "required" would only star each option.
            'required' => false,
            'placeholder' => false,
        ]);
    }

    #[Override]
    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
