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

namespace Augias\QuoteBundle\Config;

use Augias\CoreBundle\Billing\TermsDocument;
use Augias\CoreBundle\Config\NumberingConfig;
use Augias\SettingsBundle\Config\ProviderInterface;
use Augias\SettingsBundle\DTO\Config;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ConfigProvider implements ProviderInterface
{
    /** The usual markup: purchase price × this, a selling price. Empty, none. */
    public const string DEFAULT_MARKUP = 'quote/default_markup';

    /** @var array<string, mixed> */
    public const array DEFAULT_MARKUP_OPTIONS = ['input' => 'string', 'scale' => 2, 'html5' => true, 'attr' => ['min' => 1, 'max' => 100, 'step' => '0.01', 'placeholder' => '1.4']];

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return Config[]
     */
    public function provide(array $data): array
    {
        return [
            // Off: a client read « EN ATTENTE » across the invoice sent to them
            // (recette du 21/12/2026). See Version40000_85.
            new Config('quote/watermark', '0', 'quote.settings.watermark.description', CheckboxType::class),
            new Config('quote/bcc_address', null, 'quote.settings.bcc_address.description', EmailType::class),
            new Config('quote/email_subject', null, 'quote.settings.email_subject.description', TextType::class),
            // Given a prefix and the year like invoices and credit notes, so
            // that a quote number never reads like an invoice one. Only for
            // companies created from now on: those that exist keep what they
            // have, since a new prefix would start their series again at 1.
            new Config('quote/id_generation/id_prefix', 'DEV-', 'quote.settings.id_generation.id_prefix.description', TextType::class),
            new Config('quote/id_generation/id_suffix', '-{year}', 'quote.settings.id_generation.id_suffix.description', TextType::class),
            ...NumberingConfig::forSeries('quote'),
            // What a new quote opens with, worded for a business or for a private
            // individual: suggested in the company's language, the company's to change.
            ...$this->defaultTerms(TermsDocument::Quote, $data['locale'] ?? null),
            // The usual markup, a selling price from a purchase price: the
            // assistant uses it rather than ask each time (13/12/2026).
            new Config(self::DEFAULT_MARKUP, null, null, NumberType::class, self::DEFAULT_MARKUP_OPTIONS),
        ];
    }

    /**
     * @return list<Config>
     */
    private function defaultTerms(TermsDocument $document, ?string $locale): array
    {
        $configs = [];

        foreach ([true, false] as $business) {
            $configs[] = new Config(
                $document->settingKey($business),
                $this->translator->trans($document->suggestionKey($business), [], null, $locale),
                null,
                TextareaType::class,
                ['attr' => ['rows' => 5]],
            );
        }

        return $configs;
    }
}
