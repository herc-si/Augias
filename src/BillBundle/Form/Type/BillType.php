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
use Augias\BillBundle\Enum\BillKind;
use Augias\BillBundle\Tax\ReverseCharge;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Entity\Category;
use Augias\CoreBundle\Enum\CategoryUsage;
use Augias\CoreBundle\Enum\SupplyType;
use Augias\CoreBundle\Form\Type\SupplyTypeType;
use Augias\CoreBundle\Repository\CategoryRepository;
use Augias\CoreBundle\Storage\DocumentStorage;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Augias\MoneyBundle\Form\Type\CurrencyType;
use Augias\SettingsBundle\SystemConfig;
use Doctrine\ORM\EntityRepository;
use Money\Currency;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_keys;
use function implode;
use function sprintf;

/**
 * @see \Augias\BillBundle\Tests\Form\Type\BillTypeTest
 * @extends AbstractType<Bill>
 */
final class BillType extends AbstractType
{
    public function __construct(
        private readonly SystemConfig $systemConfig,
        private readonly TranslatorInterface $translator,
        private readonly CategoryRepository $categoryRepository,
        private readonly ForeignSaleBuilder $foreignSales,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $bill = $options['data'] ?? null;
        $existingSupplier = $bill instanceof Bill && $bill->hasSupplier() ? $bill->getSupplier() : null;
        // Read from the shared setting rather than from the accounting
        // profile: bills are kept whether or not the accounting module is
        // configured.
        $vatExempt = $this->systemConfig->isVatExempt();

        $builder
            // Unmapped: a brand new supplier can be typed into `newSupplierName`
            // below instead of picked here, so the Action resolves the two into
            // a single `Client` and calls `setSupplier()` itself rather than
            // letting the form's automatic property mapping do it — mapping
            // would otherwise try `setSupplier(null)` (a TypeError, the
            // property isn't nullable) whenever the "new supplier" path is used.
            ->add('supplier', EntityType::class, [
                'class' => Client::class,
                'label' => 'bill.form.supplier.label',
                'choice_label' => 'name',
                'required' => false,
                'mapped' => false,
                'data' => $existingSupplier,
                'placeholder' => 'bill.form.supplier.placeholder',
                // The supplier of the purchase being edited stays, archived since or not.
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('c')
                    ->andWhere('c.isSupplier = true')
                    ->andWhere('c.archived IS NULL OR c.archived = false OR c.id = :current')
                    ->setParameter('current', $existingSupplier?->getId(), UlidType::NAME),
                // In franchise en base, the VAT questions only matter for a
                // business abroad: the page shows them for such a supplier.
                'choice_attr' => fn (Client $supplier): array => $vatExempt && $this->foreignSales->isBusinessAbroad($supplier) ? ['data-abroad' => '1'] : [],
            ])
            ->add('newSupplierName', TextType::class, [
                'label' => 'bill.form.new_supplier_name.label',
                'help' => 'bill.form.new_supplier_name.help',
                'required' => false,
                'mapped' => false,
            ])
            // A purchase, or the supplier's credit note on one.
            ->add('kind', EnumType::class, [
                'label' => 'bill.form.kind.label',
                'class' => BillKind::class,
                'choice_label' => static fn (BillKind $kind): string => $kind->translationKey(),
                'expanded' => true,
            ])
            ->add('creditedBill', EntityType::class, [
                'class' => Bill::class,
                'label' => 'bill.form.credited_bill.label',
                'help' => 'bill.form.credited_bill.help',
                'required' => false,
                'placeholder' => 'bill.form.credited_bill.placeholder',
                'choice_label' => static fn (Bill $purchase): string => sprintf('%s — %s', $purchase->getSupplier()->getName(), $purchase->getBillNumber() ?? $purchase->getIssueDate()?->format('d/m/Y') ?? ''),
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('b')
                    ->andWhere('b.kind = :purchase')
                    ->setParameter('purchase', BillKind::Invoice->value)
                    ->orderBy('b.issueDate', 'DESC'),
            ])
            // Only shown for Stripe, by the page.
            ->add('stripeFees', CheckboxType::class, [
                'label' => 'bill.form.stripe_fees.label',
                'help' => 'bill.form.stripe_fees.help',
                'required' => false,
            ])
            ->add('billNumber', null, ['label' => 'bill.form.bill_number.label', 'required' => false])
            ->add('issueDate', DateType::class, [
                'label' => 'bill.form.issue_date.label',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('receivedDate', DateType::class, [
                'label' => 'bill.form.received_date.label',
                'help' => 'bill.form.received_date.help',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new NotNull()],
            ])
            ->add('dueDate', DateType::class, [
                'label' => 'bill.form.due_date.label',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('currencyCode', CurrencyType::class, ['label' => 'bill.form.currency.label', 'restricted' => false])
            ->add('totalAmount', MoneyType::class, [
                'label' => 'bill.form.total_amount.label',
                'currency' => $options['currency'],
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'label' => 'bill.form.category.label',
                'required' => false,
                'placeholder' => 'bill.form.category.placeholder',
                'choice_label' => 'name',
                // Categories are one shared list now, so this has to ask for
                // the purchase side only — otherwise the dropdown would offer
                // the things you sell.
                'choices' => $this->categoryRepository->sortedForUsage(CategoryUsage::Purchase),
            ])
            ->add('notes', TextareaType::class, ['label' => 'bill.form.notes.label', 'required' => false]);

        // Unmapped: written to the documents' storage by the action, once the
        // bill itself is saved.
        if (! $bill instanceof Bill || $bill->acceptsDocument()) {
            $builder->add('document', FileType::class, [
                'label' => 'bill.form.document.label',
                'help' => $bill instanceof Bill && null !== $bill->getDocumentPath() ? 'bill.form.document.help_replace' : 'bill.form.document.help',
                'required' => false,
                'mapped' => false,
                'attr' => ['accept' => implode(',', array_keys(DocumentStorage::ALLOWED_TYPES))],
                'constraints' => [
                    new File(
                        maxSize: DocumentStorage::MAX_SIZE,
                        mimeTypes: array_keys(DocumentStorage::ALLOWED_TYPES),
                        mimeTypesMessage: 'accounting.entry.attachment_unsupported_type',
                    ),
                ],
            ]);
        }

        $builder->add('taxAmount', MoneyType::class, [
            'label' => 'bill.form.tax_amount.label',
            'help' => $vatExempt ? 'bill.form.tax_amount.help_franchise' : 'bill.form.tax_amount.help',
            'currency' => $options['currency'],
            'required' => false,
        ]);

        // The two facts that decide when that VAT is deductible, asked
        // where the VAT is. In franchise en base, what was bought still
        // matters: services from a business abroad make the company liable
        // for their VAT (CGI art. 283-2).
        $builder->add('supplyType', SupplyTypeType::class, [
            'label' => 'bill.form.supply_type.label',
            'help' => $vatExempt ? null : 'bill.form.supply_type.help',
            // What was bought, not what the company sells.
            'empty_data' => SupplyType::Services->value,
            'attr' => ['class' => 'form-select'],
        ]);

        if ($vatExempt) {
            // A micro-entrepreneur reads « La facture comporte-t-elle de la
            // TVA ? » more easily than an amount of VAT that decides, out of
            // sight, whether a VAT return is owed. The amount is then only
            // asked when the answer is yes.
            $tax = $bill instanceof Bill ? $bill->getTaxAmount() : null;
            $builder->add('chargesVat', ChoiceType::class, [
                'label' => 'bill.form.charges_vat.label',
                'mapped' => false,
                'expanded' => true,
                'required' => false,
                'placeholder' => false,
                'choices' => ['bill.form.charges_vat.answer_yes' => true, 'bill.form.charges_vat.answer_no' => false],
                // Named, not the 0 and 1 a list of booleans gets by position:
                // the page reads them.
                'choice_value' => static fn (?bool $answer): string => null === $answer ? '' : ($answer ? 'yes' : 'no'),
                'data' => null !== $tax && ! $tax->isZero(),
            ]);
        } else {
            $builder->add('supplierVatOnDebits', CheckboxType::class, [
                'label' => 'bill.form.supplier_vat_on_debits.label',
                'help' => 'bill.form.supplier_vat_on_debits.help',
                'required' => false,
            ]);
        }

        // Only read for a purchase from a business abroad that charged
        // no VAT: the company then accounts for it itself, at this rate.
        $builder->add('reverseChargeRate', ChoiceType::class, [
            'label' => 'bill.form.reverse_charge_rate.label',
            'help' => $vatExempt ? null : 'bill.form.reverse_charge_rate.help',
            'required' => false,
            'placeholder' => 'bill.form.reverse_charge_rate.placeholder',
            'choices' => array_combine(
                array_map(static fn (string $rate): string => str_replace('.', ',', $rate) . ' %', ReverseCharge::RATES),
                ReverseCharge::RATES,
            ),
            'choice_translation_domain' => false,
            'attr' => ['class' => 'form-select'],
        ]);

        if ($vatExempt) {
            // « Non » clears an amount left in the field, or read from the
            // supplier's PDF; « Oui » needs the amount, or the purchase would
            // pass for one bearing none and a VAT return would be owed.
            $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event): void {
                $form = $event->getForm();
                $bill = $event->getData();

                if (! $bill instanceof Bill || ! $this->foreignSales->isBusinessAbroad($form->get('supplier')->getData())) {
                    return;
                }

                $chargesVat = $form->get('chargesVat')->getData();

                if (false === $chargesVat) {
                    $bill->setTaxAmount(null);

                    return;
                }

                $tax = $bill->getTaxAmount();

                if (true === $chargesVat && (null === $tax || $tax->isZero())) {
                    $form->get('taxAmount')->addError(new FormError(
                        $this->translator->trans('bill.constraint.tax_amount_required', [], 'validators'),
                    ));
                }
            });
        }

        // `supplier` was made optional so a brand new supplier can be typed
        // into `newSupplierName` instead of picked from the list (handled by
        // the Action once the form is valid) — but exactly one of the two is
        // required, which plain field-level constraints can't express.
        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();

            if ($form->get('supplier')->getData() === null && trim((string) $form->get('newSupplierName')->getData()) === '') {
                // Translated here, not left as a key: the form theme puts a
                // constraint violation through the translator on its way to the
                // page, but not a FormError added by hand — so the key was what
                // the user read.
                $form->get('supplier')->addError(new FormError(
                    $this->translator->trans('bill.constraint.supplier_required', [], 'validators'),
                ));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Bill::class,
            // The company's currency, not a hardcoded EUR: the money field
            // scales by the currency's own decimal count, so a wrong one
            // silently misplaces the decimal point for JPY and BHD.
            'currency' => $this->systemConfig->getCurrency(),
        ]);

        $resolver->setAllowedTypes('currency', Currency::class);
    }

    public function getBlockPrefix(): string
    {
        return 'bill';
    }
}
