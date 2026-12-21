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

namespace Augias\QuoteBundle\Form\Type;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\ClientBundle\Form\ClientAutocompleteType;
use Augias\CoreBundle\Enum\CustomFieldTarget;
use Augias\CoreBundle\Form\LineOrderFields;
use Augias\CoreBundle\Form\Type\CustomFieldValueCollectionType;
use Augias\CoreBundle\Form\Type\DiscountType;
use Augias\CoreBundle\Generator\BillingIdGenerator;
use Augias\MoneyBundle\Form\Type\HiddenMoneyType;
use Augias\QuoteBundle\DTO\QuoteFormDTO;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteClientMode;
use Augias\SaasBundle\Feature\Feature;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Form\Type\InvoiceTaxType;
use Augias\TaxBundle\Service\TaxAvailability;
use Doctrine\ORM\EntityRepository;
use JsonException;
use Money\Currency;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\LiveComponent\Form\Type\LiveCollectionType;
use Symfonycasts\DynamicForms\DependentField;
use Symfonycasts\DynamicForms\DynamicFormBuilder;

/**
 * @see \Augias\QuoteBundle\Tests\Form\Type\QuoteTypeTest
 * @extends AbstractType<QuoteFormDTO>
 */
class QuoteType extends AbstractType
{
    public function __construct(
        private readonly SystemConfig $systemConfig,
        private readonly BillingIdGenerator $billingIdGenerator,
        private readonly FeatureGate $featureGate,
        private readonly TaxAvailability $taxAvailability,
    ) {
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws JsonException
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder = new DynamicFormBuilder($builder);

        $builder->add(
            'clientMode',
            EnumType::class,
            [
                'class' => QuoteClientMode::class,
                'expanded' => true,
                'label' => false,
                'choice_label' => static fn (QuoteClientMode $mode): string => 'client_mode.' . $mode->value,
            ]
        );

        // Existing client selection (mode='existing')
        $builder->addDependent('client', 'clientMode', function (DependentField $field, ?QuoteClientMode $mode): void {
            if ($mode === QuoteClientMode::Existing) {
                $field->add(
                    ClientAutocompleteType::class,
                    [
                        'attr' => [
                            'class' => 'client-select',
                        ],
                        'placeholder' => 'quote.client.choose',
                    ]
                );
            }
        });

        // Inline client fields (mode='new')
        $builder->addDependent('newClientName', 'clientMode', function (DependentField $field, ?QuoteClientMode $mode): void {
            if ($mode === QuoteClientMode::NewClient) {
                $field->add(
                    TextType::class,
                    [
                        'label' => 'client.name',
                    ]
                );
            }
        });

        $builder->addDependent('newClientIsCompany', 'clientMode', function (DependentField $field, ?QuoteClientMode $mode): void {
            if ($mode === QuoteClientMode::NewClient) {
                $field->add(
                    ChoiceType::class,
                    [
                        'label' => 'client.form.kind.label',
                        'choices' => [
                            'client.form.kind.company' => true,
                            'client.form.kind.individual' => false,
                        ],
                        'expanded' => true,
                        'empty_data' => '1',
                    ]
                );
            }
        });

        $builder->addDependent('newClientSiret', 'clientMode', function (DependentField $field, ?QuoteClientMode $mode): void {
            if ($mode === QuoteClientMode::NewClient) {
                $field->add(
                    TextType::class,
                    [
                        'label' => 'client.form.siret',
                        'required' => false,
                        'attr' => ['inputmode' => 'numeric', 'maxlength' => 14],
                    ]
                );
            }
        });

        $builder->addDependent('newContactFirstName', 'clientMode', function (DependentField $field, ?QuoteClientMode $mode): void {
            if ($mode === QuoteClientMode::NewClient) {
                $field->add(
                    TextType::class,
                    [
                        'label' => 'contact.firstName',
                    ]
                );
            }
        });

        $builder->addDependent('newContactLastName', 'clientMode', function (DependentField $field, ?QuoteClientMode $mode): void {
            if ($mode === QuoteClientMode::NewClient) {
                $field->add(
                    TextType::class,
                    [
                        'label' => 'contact.lastName',
                        'required' => false,
                    ]
                );
            }
        });

        $builder->addDependent('newContactEmail', 'clientMode', function (DependentField $field, ?QuoteClientMode $mode): void {
            if ($mode === QuoteClientMode::NewClient) {
                $field->add(
                    EmailType::class,
                    [
                        'label' => 'contact.email',
                    ]
                );
            }
        });

        $builder->add(
            'discount',
            DiscountType::class,
            [
                'required' => false,
                'label' => 'billing.discount',
                'currency' => $options['currency']
            ]
        );

        LineOrderFields::addToDocument($builder);

        $builder->add(
            'lines',
            LiveCollectionType::class,
            [
                'entry_type' => ItemType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'required' => false,
                'entry_options' => [
                    'currency' => $options['currency'],
                ],
            ]
        );

        // Withholding and invoice-level adjustments are a VAT-side concern;
        // a company outside the scope of VAT is not shown them.
        if ($this->taxAvailability->isOffered()) {
            $builder->add(
                'invoiceTaxes',
                LiveCollectionType::class,
                [
                    'entry_type' => InvoiceTaxType::class,
                    'allow_add' => true,
                    'allow_delete' => true,
                    'required' => false,
                    'by_reference' => false,
                    'label' => 'billing.withholding',
                    'attr' => [
                        'data-controller' => 'invoice-tax',
                    ],
                ]
            );
        }

        $dto = $options['data'] ?? new QuoteFormDTO();

        // Generate quote ID if not set (for new quotes)
        $data = $dto->quoteId !== '' ? $dto->quoteId : $this->billingIdGenerator->generate(new Quote(), ['field' => 'quoteId']);

        $builder->add('quoteId', null, [
                'label' => 'form.field.quote_id', 'data' => $data]);

        // Several lines: payment term, penalties, recovery fee… each kept on its own.
        $builder->add('subject', TextType::class, [
            'label' => 'form.field.subject',
            'help' => 'form.field.subject_help',
            'required' => false,
            'attr' => ['maxlength' => 255],
        ]);
        // How long the offer holds: past it, the client can no longer accept
        // the quote from its link (02/12/2026). Left empty, it holds until
        // answered.
        $builder->add('due', DateType::class, [
            'widget' => 'single_text',
            'label' => 'quote.valid_until',
            'help' => 'quote.valid_until_help',
            'required' => false,
            'input' => 'datetime_immutable',
        ]);
        $builder->add('terms', TextareaType::class, ['label' => 'form.field.terms', 'required' => false, 'attr' => ['rows' => 4]]);
        $builder->add('notes', null, ['help' => 'billing.notes_help']);
        $builder->add('total', HiddenMoneyType::class, ['currency' => $options['currency']]);
        $builder->add('baseTotal', HiddenMoneyType::class, ['currency' => $options['currency']]);
        $builder->add('tax', HiddenMoneyType::class, ['currency' => $options['currency']]);

        $builder->addDependent('users', 'client', function (DependentField $field, ?Client $client): void {
            if (! $client instanceof Client || ! $client->getId() instanceof Ulid) {
                return;
            }

            $clientId = $client->getId();
            $field->add(
                EntityType::class,
                [
                    'class' => Contact::class,
                    'expanded' => true,
                    'multiple' => true,
                    'query_builder' => fn (EntityRepository $repo) => $repo->createQueryBuilder('c')
                        ->where('c.client = :client')
                        ->setParameter('client', $clientId, UlidType::NAME),
                ]
            );
        });

        if ($this->featureGate->isEnabled(Feature::CustomFields->value)) {
            $builder->add('customFields', CustomFieldValueCollectionType::class, [
                'target' => CustomFieldTarget::QUOTE,
                'existing_target_id' => $options['existing_target_id'],
                'manage_persistence' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(
            [
                'data_class' => QuoteFormDTO::class,
                'currency' => $this->systemConfig->getCurrency(),
                'existing_target_id' => null,
                // Saved as a draft: the recipients can wait until it is
                // finalised or sent.
                'draft' => false,
                'validation_groups' => function (FormInterface $form) {
                    $data = $form->getData();
                    $groups = ['Default'];
                    if ($data instanceof QuoteFormDTO) {
                        if ($data->clientMode === QuoteClientMode::NewClient) {
                            $groups[] = 'new_client';
                        } else {
                            $groups[] = 'existing_client';

                            if (! $form->getConfig()->getOption('draft')) {
                                $groups[] = 'recipients';
                            }
                        }
                    }

                    return $groups;
                },
            ]
        )
            ->setAllowedTypes('currency', [Currency::class])
            ->setAllowedTypes('draft', 'bool')
            ->setAllowedTypes('existing_target_id', [Ulid::class, 'null']);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'quote';
    }
}
