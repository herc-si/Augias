<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\AccountingBundle\Form\Type;

use Augias\CoreBundle\Enum\VatExemptGround;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<string>
 */
final class VatExemptGroundChoiceType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $choices = [];

        foreach (VatExemptGround::cases() as $ground) {
            $choices['accounting.vat_exempt_ground.' . $ground->value] = $ground->value;
        }

        $resolver->setDefaults(['choices' => $choices, 'placeholder' => false]);
    }

    #[Override]
    public function getParent(): string
    {
        return ChoiceType::class;
    }
}
