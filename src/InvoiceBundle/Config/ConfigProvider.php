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

namespace Augias\InvoiceBundle\Config;

use Augias\CoreBundle\Billing\TermsDocument;
use Augias\CoreBundle\Config\NumberingConfig;
use Augias\ElectronicInvoicingBundle\Form\Type\EReportingSwitchType;
use Augias\SaasBundle\Feature\Feature;
use Augias\SettingsBundle\Config\ProviderInterface;
use Augias\SettingsBundle\DTO\Config;
use Augias\SettingsBundle\SystemConfig;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ConfigProvider implements ProviderInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return Config[]
     */
    public function provide(array $data): array
    {
        $today = $this->clock->now()->format('Y-m-d');

        return [
            // Off: a client read « EN ATTENTE » across the invoice sent to them
            // (recette du 21/12/2026). See Version40000_85.
            new Config('invoice/watermark', '0', 'invoice.settings.watermark.description', CheckboxType::class),
            // Invoice settings rather than company ones: it is about what an
            // invoice has to carry and where it goes.
            new Config(
                SystemConfig::ELECTRONIC_INVOICING_CONFIG_PATH,
                '0',
                'tax.electronic_invoicing.description',
                CheckboxType::class,
                ['label' => 'tax.electronic_invoicing.label'],
            ),
            // On for a new company, from the day it signs up: it is not asked
            // (Rémi, 09/12/2026), and can turn it off in the settings until the
            // date the law requires it.
            new Config(
                SystemConfig::EREPORTING_SINCE_CONFIG_PATH,
                $today,
                'einvoicing.ereporting.switch.help',
                EReportingSwitchType::class,
                ['label' => 'einvoicing.ereporting.switch.label'],
            ),
            new Config(
                SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH,
                $today,
                'einvoicing.ereporting.switch_abroad.help',
                EReportingSwitchType::class,
                ['label' => 'einvoicing.ereporting.switch_abroad.label'],
            ),
            new Config(
                SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH,
                $today,
                'einvoicing.ereporting.switch_purchases_abroad.help',
                EReportingSwitchType::class,
                ['label' => 'einvoicing.ereporting.switch_purchases_abroad.label'],
            ),
            new Config('invoice/bcc_address', null, 'invoice.settings.bcc_address.description', EmailType::class),
            new Config('invoice/email_subject', null, 'invoice.settings.email_subject.description', TextType::class),
            new Config('invoice/id_generation/id_prefix', 'FACT-', 'invoice.settings.id_generation.id_prefix.description', TextType::class),
            // The year is a placeholder, not a literal: written out as -2026 it
            // would still read 2026 next January. {year} is resolved every time
            // an id is generated.
            new Config('invoice/id_generation/id_suffix', '-{year}', 'invoice.settings.id_generation.id_suffix.description', TextType::class),
            ...NumberingConfig::forSeries('invoice'),
            // What a new invoice opens with, worded for a business or for a private
            // individual: suggested in the company's language, the company's to change.
            ...$this->defaultTerms(TermsDocument::Invoice, $data['locale'] ?? null),
            // A credit note is numbered in a series of its own.
            new Config('credit_note/id_generation/id_prefix', 'AV-', 'credit_note.settings.id_generation.id_prefix.description', TextType::class),
            new Config('credit_note/id_generation/id_suffix', '-{year}', 'credit_note.settings.id_generation.id_suffix.description', TextType::class),
            ...NumberingConfig::forSeries('credit_note'),
            // How a credit note's amount comes back: one text, whoever the client.
            new Config(
                TermsDocument::CreditNote->settingKey(),
                $this->translator->trans(TermsDocument::CreditNote->suggestionKey(), [], null, $data['locale'] ?? null),
                null,
                TextareaType::class,
                ['attr' => ['rows' => 3]],
            ),
            new Config(
                'invoice/reminder/enabled',
                '1',
                'invoice.settings.reminder.enabled.description',
                CheckboxType::class,
                ['feature_gated' => Feature::AutomatedReminders->value],
            ),
            new Config(
                'invoice/reminder/pre_due_enabled',
                '1',
                'invoice.settings.reminder.pre_due_enabled.description',
                CheckboxType::class,
                ['feature_gated' => Feature::AutomatedReminders->value],
            ),
            new Config(
                'invoice/reminder/pre_due_days',
                '3',
                'invoice.settings.reminder.pre_due_days.description',
                IntegerType::class,
                ['attr' => ['min' => 0, 'max' => 30], 'feature_gated' => Feature::AutomatedReminders->value],
            ),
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
