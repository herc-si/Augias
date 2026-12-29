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

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Intervention;
use Augias\CoreBundle\Storage\DocumentStorage;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_filter;
use function implode;

/**
 * @extends AbstractType<Intervention>
 */
final class InterventionType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Client $client */
        $client = $options['client'];

        $builder
            ->add('title', TextType::class, [
                'label' => 'client.intervention.form.title',
                'attr' => ['maxlength' => 125],
            ])
            ->add('date', DateType::class, [
                'label' => 'client.intervention.form.date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new NotBlank()],
            ])
            ->add('performedBy', TextType::class, [
                'label' => 'client.intervention.form.performed_by',
                'required' => false,
                'attr' => ['maxlength' => 125],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'client.intervention.form.description',
                'required' => false,
                'attr' => ['rows' => 5],
            ])
            ->add('supplies', CollectionType::class, [
                'label' => false,
                'entry_type' => InterventionSupplyType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype_name' => '__supply__',
                'error_bubbling' => false,
            ])
            ->add('newPhotos', FileType::class, [
                'label' => 'client.intervention.form.photos',
                'help' => 'client.intervention.form.photos_help',
                'required' => false,
                'mapped' => false,
                'multiple' => true,
                // Any picture, so that a phone offers its camera; what cannot be
                // opened here is refused by PhotoReducer.
                'attr' => ['accept' => 'image/*'],
                'constraints' => [new All([new File(maxSize: DocumentStorage::MAX_SIZE)])],
            ])
            ->add('photos', CollectionType::class, [
                'label' => false,
                'entry_type' => InterventionPhotoType::class,
                'entry_options' => ['label' => false],
                'allow_add' => false,
                'allow_delete' => false,
            ]);

        // Only this client's: another's would be tied to the wrong work.
        if (! $client->getQuotes()->isEmpty()) {
            $builder->add('quote', EntityType::class, [
                'class' => Quote::class,
                'label' => 'client.intervention.form.quote',
                'required' => false,
                'choices' => $client->getQuotes(),
                'choice_label' => static fn (Quote $quote): string => implode(' · ', array_filter([$quote->getQuoteId(), (string) $quote->getSubject()])),
            ]);
        }

        if (! $client->getInvoices()->isEmpty()) {
            $builder->add('invoice', EntityType::class, [
                'class' => Invoice::class,
                'label' => 'client.intervention.form.invoice',
                'required' => false,
                'choices' => $client->getInvoices(),
                // A draft has no number yet.
                'choice_label' => fn (Invoice $invoice): string => implode(' · ', array_filter([
                    $invoice->isNumbered() ? $invoice->getInvoiceId() : $this->translator->trans('invoice.title_draft'),
                    (string) $invoice->getSubject(),
                ])),
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults(['data_class' => Intervention::class])
            ->setRequired('client')
            ->setAllowedTypes('client', Client::class);
    }
}
