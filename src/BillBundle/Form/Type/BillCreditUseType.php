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

namespace Augias\BillBundle\Form\Type;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillCreditKind;
use Brick\Math\BigNumber;
use DateTimeImmutable;
use Money\Currency;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Uses what is left of a supplier's credit note: set against one of the
 * supplier's purchases still to pay, or recorded as paid back.
 *
 * @see \Augias\BillBundle\Action\CreditUse
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class BillCreditUseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<Bill> $purchases */
        $purchases = $options['purchases'];

        $builder
            ->add('kind', EnumType::class, [
                'label' => 'bill.credit.form.kind',
                'class' => BillCreditKind::class,
                'choice_label' => static fn (BillCreditKind $kind): string => $kind->translationKey(),
                'expanded' => true,
                // Nothing to set it against: refunded is all there is.
                'choices' => [] === $purchases ? [BillCreditKind::Refund] : BillCreditKind::cases(),
                'data' => [] === $purchases ? BillCreditKind::Refund : BillCreditKind::Offset,
            ])
            ->add('bill', ChoiceType::class, [
                'label' => 'bill.credit.form.bill',
                'choices' => $purchases,
                'choice_value' => static fn (?Bill $bill): string => (string) $bill?->getId(),
                'choice_label' => static fn (Bill $bill): string => (string) ($bill->getBillNumber() ?? $bill->getIssueDate()?->format('d/m/Y')),
                'required' => false,
                'placeholder' => false,
            ])
            ->add('amount', MoneyType::class, [
                'label' => 'bill.credit.form.amount',
                'currency' => $options['currency'],
                'data' => $options['amount'],
                // A money object as data, not a class to map onto.
                'data_class' => null,
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Callback(static function (?BigNumber $value, ExecutionContextInterface $context): void {
                        if (null !== $value && ! $value->isPositive()) {
                            $context->buildViolation('bill.credit.error.amount')->addViolation();
                        }
                    }),
                ],
            ])
            ->add('allocatedOn', DateType::class, [
                'label' => 'bill.credit.form.date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'data' => new DateTimeImmutable('today'),
            ])
            ->add('notes', TextType::class, [
                'label' => 'bill.credit.form.notes',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['currency', 'purchases', 'amount']);
        $resolver->setAllowedTypes('currency', Currency::class);
        $resolver->setAllowedTypes('purchases', 'array');
        $resolver->setAllowedTypes('amount', BigNumber::class);
    }

    public function getBlockPrefix(): string
    {
        return 'bill_credit_use';
    }
}
