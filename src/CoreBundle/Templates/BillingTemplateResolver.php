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

namespace Augias\CoreBundle\Templates;

use Augias\CoreBundle\Contracts\PaidSubscriptionGateInterface;
use Augias\CoreBundle\Entity\Company;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use Augias\SaasBundle\Feature\Feature;
use Augias\SettingsBundle\SystemConfig;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Toggler\ToggleInterface;

/**
 * Resolves which Twig template renders an invoice or quote for a given
 * channel (PDF, email body, browser view).
 *
 * The company-selected design template (the `design/template` setting) is
 * used as chosen on a self-hosted install. On the hosted service it only
 * takes effect when every gate passes at render time; otherwise the house
 * design, Augias ({@see BillingTemplateRegistry::HOUSE_SLUG}), is used — it is
 * also what a company that chose nothing gets. Gating at render
 * time — the same pattern as `hide_powered_by` + `feature_enabled()` — means
 * a plan downgrade, an ended trial or a paused subscription automatically
 * falls back to the default without any state to clean up.
 *
 * @see \Augias\CoreBundle\Tests\Templates\BillingTemplateResolverTest
 */
final readonly class BillingTemplateResolver
{
    public const string TEMPLATE_SETTING_KEY = 'design/template';

    public function __construct(
        private BillingTemplateRegistry $registry,
        private SystemConfig $systemConfig,
        private FeatureGate $featureGate,
        private PaidSubscriptionGateInterface $subscriptionGate,
        private ToggleInterface $toggle,
    ) {
    }

    /**
     * The template to render, falling back to the built-in pages.
     */
    public function resolve(Invoice | Quote $document, BillingTemplateChannel $channel): string
    {
        return $this->customTemplate($document, $channel)
            ?? self::defaultTemplate($this->documentType($document), $channel);
    }

    /**
     * The design template for this document/channel: the company's choice, or
     * the house design when it chose nothing or — hosted — may not use the one
     * it chose. Null only when not even the house design has this variant: the
     * built-in pages are then used.
     */
    public function customTemplate(Invoice | Quote $document, BillingTemplateChannel $channel): ?string
    {
        // A document not yet tied to a company reads the one being worked in.
        $company = null === $document->getCompanyId() ? null : $document->getCompany();
        $slug = $this->systemConfig->get(self::TEMPLATE_SETTING_KEY, $company);

        // Nothing chosen, or the old built-in "default": the house design.
        if (null === $slug || '' === $slug || BillingTemplateRegistry::DEFAULT_SLUG === $slug) {
            $slug = BillingTemplateRegistry::HOUSE_SLUG;
        }

        // Self-hosted, the templates are on the disk and the choice is the
        // owner's: no plan, no subscription to ask. Hosted, any design but the
        // house one needs both; without them the house design is used.
        if (BillingTemplateRegistry::HOUSE_SLUG !== $slug && $this->toggle->isActive('saas_enabled') && ! $this->mayChoose($company)) {
            $slug = BillingTemplateRegistry::HOUSE_SLUG;
        }

        return $this->registry->templatePath($slug, $this->documentType($document), $channel)
            ?? $this->registry->templatePath(BillingTemplateRegistry::HOUSE_SLUG, $this->documentType($document), $channel);
    }

    public static function defaultTemplate(BillingDocumentType $documentType, BillingTemplateChannel $channel): string
    {
        return match ([$documentType, $channel]) {
            [BillingDocumentType::Invoice, BillingTemplateChannel::Pdf] => '@AugiasInvoice/Pdf/invoice.html.twig',
            [BillingDocumentType::Invoice, BillingTemplateChannel::Email] => '@AugiasInvoice/Email/invoice.html.twig',
            [BillingDocumentType::Invoice, BillingTemplateChannel::View] => '@AugiasInvoice/external_invoice_view.html.twig',
            [BillingDocumentType::Quote, BillingTemplateChannel::Pdf] => '@AugiasQuote/Pdf/quote.html.twig',
            [BillingDocumentType::Quote, BillingTemplateChannel::Email] => '@AugiasQuote/Email/quote.html.twig',
            [BillingDocumentType::Quote, BillingTemplateChannel::View] => '@AugiasQuote/quote_template.html.twig',
        };
    }

    private function mayChoose(?Company $company): bool
    {
        return $company instanceof Company
            && $this->subscriptionGate->isActive($company)
            && $this->featureGate->isEnabled(Feature::CustomTemplates->value, $company);
    }

    private function documentType(Invoice | Quote $document): BillingDocumentType
    {
        return $document instanceof Quote ? BillingDocumentType::Quote : BillingDocumentType::Invoice;
    }
}
