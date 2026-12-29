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

use Augias\ClientBundle\Entity\InterventionPhoto;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A photograph already saved: its caption, and whether it stays.
 *
 * @extends AbstractType<InterventionPhoto>
 */
final class InterventionPhotoType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('caption', TextType::class, [
                'label' => 'client.intervention.form.caption',
                'required' => false,
                'attr' => ['maxlength' => 125],
            ])
            ->add('remove', CheckboxType::class, [
                'label' => 'client.intervention.form.remove_photo',
                'required' => false,
                'mapped' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => InterventionPhoto::class]);
    }
}
