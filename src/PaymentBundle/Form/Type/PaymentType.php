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

namespace Augias\PaymentBundle\Form\Type;

use Augias\PaymentBundle\Entity\PaymentMethod;
use Brick\Math\BigNumber;
use DateTimeImmutable;
use Doctrine\Persistence\ManagerRegistry;
use Money\Currency;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\UX\StimulusBundle\Helper\StimulusHelper;

/**
 * @see \Augias\PaymentBundle\Tests\Form\Type\PaymentTypeTest
 * @extends AbstractType<array{payment_method: mixed, amount: string, capture_online: bool, paid_date: DateTimeImmutable, reference: mixed, notes: string}>
 */
class PaymentType extends AbstractType
{
    private const string STIMULUS_CONTROLLER = 'capture_payment';

    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly StimulusHelper $stimulusHelper,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $paymentMethodRepository = $this->registry->getRepository(PaymentMethod::class);

        $attributes = $this->stimulusHelper->createStimulusAttributes();
        $attributes->addTarget(self::STIMULUS_CONTROLLER, 'paymentMethod');

        $builder->add(
            'payment_method',
            EntityType::class,
            [
                'label' => 'form.field.payment_method',
                'class' => PaymentMethod::class,
                'choices' => $paymentMethodRepository->getAvailablePaymentMethods($options['user'] !== null),
                'required' => true,
                'preferred_choices' => $options['preferred_choices'],
                'constraints' => new Assert\NotBlank(),
                'placeholder' => 'payment.form.payment_method.placeholder',
                'choice_attr' => fn (PaymentMethod $paymentMethod) => ['data-offline' => $paymentMethod->isOffline()],
                'attr' => $attributes->toArray(),
            ]
        );

        $builder->add(
            'amount',
            MoneyType::class,
            [
                'label' => 'form.field.amount',
                'currency' => $options['currency'],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Callback(function (BigNumber $value, ExecutionContextInterface $context): void {
                        if ($value->isZero() || $value->isNegative()) {
                            $context->buildViolation('This value should be greater than {{ compared_value }}.')
                                ->setParameter('{{ value }}', (string) $value->toBigDecimal()->toFloat())
                                ->setParameter('{{ compared_value }}', '0')
                                ->addViolation();
                        }
                    }),
                ],
            ]
        );

        if (null !== $options['user']) {
            $attributes = $this->stimulusHelper->createStimulusAttributes();
            $attributes->addTarget(self::STIMULUS_CONTROLLER, 'captureOnline');

            $builder->add('capture_online', CheckboxType::class, [
                'label' => 'form.field.capture_online', 'data' => true, 'row_attr' => $attributes->toArray()]);
            // The day the money came in, which is the date the books record:
            // a transfer received last week is entered today. Not asked of a
            // client paying online, whose payment completes as it happens.
            $builder->add('paid_date', DateType::class, [
                'label' => 'payment.paid_date.label',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'data' => new DateTimeImmutable('today'),
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\LessThanOrEqual('today', message: 'payment.paid_date.future'),
                ],
            ]);
            $builder->add('reference', null, [
                'label' => 'form.field.reference', 'required' => false]);
            $builder->add('notes', TextareaType::class, [
                'label' => 'form.field.notes', 'required' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $attributes = $this->stimulusHelper->createStimulusAttributes();
        $attributes->addController(self::STIMULUS_CONTROLLER);

        $resolver->setRequired(['user', 'preferred_choices']);
        $resolver->setDefault('currency', null);
        $resolver->setDefault('attr', $attributes->toArray());
        $resolver->setAllowedTypes('currency', ['null', Currency::class]);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'payment';
    }
}
