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

namespace Augias\CoreBundle\Form\Extension;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

#[AutoconfigureTag('form.type_extension', attributes: ['priority' => -1])]
class TogglePasswordExtension extends AbstractTypeExtension
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'toggle' => true,
            'visible_label' => new TranslatableMessage('form.password.show'),
            'hidden_label' => new TranslatableMessage('form.password.hide'),
        ]);
    }

    public static function getExtendedTypes(): iterable
    {
        yield PasswordType::class;
    }
}
