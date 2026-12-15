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

namespace Augias\PaymentBundle\Form\Type;

use Augias\PaymentBundle\Entity\PaymentMethod;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use WeakMap;
use function in_array;
use function is_array;
use function is_string;
use function trim;

/**
 * @see \Augias\PaymentBundle\Tests\Form\Type\PaymentMethodTypeTest
 * @extends AbstractType<array{name: mixed, enabled: bool, config: mixed}>
 */
class PaymentMethodType extends AbstractType
{
    /**
     * The secrets filled in from the saved ones, by form: those are never
     * shown back, a key just typed still is.
     *
     * @var WeakMap<object, list<string>>|null
     */
    private static ?WeakMap $filled = null;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add(
            'name',
            null,
            [
                'label' => 'payment.gateway.field.name.label',
                'help' => 'payment.gateway.field.name.help',
                'attr' => ['placeholder' => 'payment.gateway.field.name.placeholder'],
            ]
        );

        $builder->add(
            'enabled',
            CheckboxType::class,
            [
                'required' => false,
                'label' => 'payment.gateway.field.enabled.label',
                'help' => 'payment.gateway.field.enabled.help',
                'label_attr' => ['class' => 'switch-custom'],
            ]
        );

        if (null !== $options['config']) {
            $builder->add('config', $options['config']);

            // A secret is never sent back to the page: left empty, the one
            // saved is kept, rather than asked for again to change the name
            // or test the connection (14/12/2026).
            $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
                $submitted = $event->getData();
                $saved = self::savedSecrets($event->getForm());
                $filled = [];

                if (! is_array($submitted) || $saved === []) {
                    return;
                }

                $config = is_array($submitted['config'] ?? null) ? $submitted['config'] : [];

                foreach ($saved as $name => $value) {
                    if (trim((string) ($config[$name] ?? '')) === '') {
                        $config[$name] = $value;
                        $filled[] = $name;
                    }
                }

                self::$filled ??= new WeakMap();
                self::$filled[$event->getForm()] = $filled;
                $submitted['config'] = $config;
                $event->setData($submitted);
            });
        }
    }

    #[Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        foreach (self::savedSecrets($form) as $name => $value) {
            $field = $view['config'][$name] ?? null;

            if ($field instanceof FormView) {
                // Filled in on submit, it is never sent back to the page.
                if (! $form->isSubmitted() || in_array($name, self::$filled[$form] ?? [], true)) {
                    $field->vars['value'] = '';
                }

                $field->vars['required'] = false;
                $field->vars['attr']['placeholder'] = 'payment.gateway.field.secret_saved';
            }
        }
    }

    /**
     * The secrets the method has saved, by field: those its config form asks
     * for in a password field.
     *
     * @param FormInterface<mixed> $form
     *
     * @return array<string, string>
     */
    public static function savedSecrets(FormInterface $form): array
    {
        $method = $form->getData();

        if (! $method instanceof PaymentMethod || ! $form->has('config')) {
            return [];
        }

        $saved = $method->getConfig() ?? [];
        $secrets = [];

        foreach ($form->get('config') as $name => $field) {
            $value = $saved[$name] ?? null;

            if ($field->getConfig()->getType()->getInnerType() instanceof PasswordType && is_string($value) && trim($value) !== '') {
                $secrets[(string) $name] = $value;
            }
        }

        return $secrets;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['config']);
        $resolver->setAllowedTypes('config', ['string', 'null']);

        $resolver->setDefaults(
            [
                'validation_groups' => function (FormInterface $form): bool | string {
                    // If the method is disabled, don't use any constraints
                    if (false === $form->get('enabled')->getData()) {
                        return false;
                    }

                    // Otherwise, use the default validation group
                    return 'Default';
                },
            ]
        );
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'payment_methods';
    }
}
