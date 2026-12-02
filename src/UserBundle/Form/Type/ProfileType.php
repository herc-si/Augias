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

namespace Augias\UserBundle\Form\Type;

use Augias\CoreBundle\Form\Type\LocaleType;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Security\MobileNumber;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * @see \Augias\UserBundle\Tests\Form\Type\ProfileTypeTest
 * @extends AbstractType<User>
 */
class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName')
            ->add('lastName')
            ->add('email', EmailType::class)
            ->add('mobile', TelType::class, [
                'required' => false,
                'empty_data' => '',
                'label' => 'profile.edit.mobile.label',
                'help' => 'profile.edit.mobile.help',
                'constraints' => [new Regex(pattern: MobileNumber::PATTERN, message: 'user.mobile.invalid')],
                'attr' => [
                    'autocomplete' => 'tel',
                    'inputmode' => 'tel',
                ],
            ])
            // Asked only when the mobile changes, for an account with a
            // second factor: whoever took a session or a password must not
            // put their own number in (EditProfile).
            ->add('second_factor_code', TextType::class, [
                'label' => 'profile.edit.second_factor_code.label',
                'help' => 'profile.edit.second_factor_code.help',
                'required' => false,
                'mapped' => false,
                'attr' => [
                    'autocomplete' => 'one-time-code',
                    'inputmode' => 'text',
                ],
            ])
            ->add('locale', LocaleType::class, [
                'label' => 'profile.edit.locale.label',
                'help' => 'profile.edit.locale.help',
                'placeholder' => 'profile.edit.locale.placeholder',
                'required' => false,
                'mapped' => false,
            ])
            ->add('current_password', PasswordType::class, [
                'label' => 'change_password.form.current_password',
                'mapped' => false,
                'constraints' => [
                    new NotBlank(),
                    new UserPassword(),
                ],
                'attr' => [
                    'autocomplete' => 'current-password',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'csrf_token_id' => 'profile',
        ]);
    }
}
