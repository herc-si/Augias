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

namespace Augias\SaasBundle\Feature;

/**
 * Single source of truth for the marketing copy shown on gated-feature
 * surfaces (full-page gate, inline banner). Keyed by the `Feature` enum so
 * the catalogue cannot drift from the gates that actually fire.
 *
 * Twig templates consume this via the `feature_copy()` Twig function. When
 * a Twig caller passes an explicit `headline`, `description`, `icon`, or
 * `bullets` parameter, it overrides the registry value for that one render.
 *
 * Strings are stored in English and translated downstream by `|trans` in
 * the template — translators override via the standard message catalogue.
 * @see \Augias\SaasBundle\Tests\Feature\FeatureCopyRegistryTest
 */
final readonly class FeatureCopyRegistry
{
    public function get(string $featureKey): ?FeatureCopy
    {
        $feature = Feature::tryFrom($featureKey);

        if ($feature === null) {
            return null;
        }

        return match ($feature) {
            Feature::TotalClients => new FeatureCopy(
                icon: 'tabler:users-plus',
                headline: 'Client limit reached',
                description: 'Manage more clients without juggling separate accounts. Upgrade to keep adding new business as you grow.',
                bullets: [
                    'Higher (or unlimited) client cap',
                    'Same workflows, no migration',
                    'Upgrade or downgrade anytime',
                ],
            ),
            Feature::InvoicesPerMonth => new FeatureCopy(
                icon: 'tabler:file-invoice',
                headline: 'Monthly invoice limit reached',
                description: 'Keep billing without interruption. Higher plans lift the monthly cap so your cashflow never has to wait.',
                bullets: [
                    'Higher (or unlimited) monthly invoices',
                    'No throttling at month-end',
                    'Recurring invoices keep firing',
                ],
            ),
            Feature::TeamSeats => new FeatureCopy(
                icon: 'tabler:users-group',
                headline: 'Invite your team',
                description: 'Bring teammates into Augias so quoting, invoicing and follow-up stop being a one-person job.',
                bullets: [
                    'Multiple seats with role-based access',
                    'Shared client and invoice history',
                    'Per-user activity audit trail',
                ],
            ),
            Feature::Quotes => new FeatureCopy(
                icon: 'tabler:file-text',
                headline: 'Send professional quotes',
                description: "Win more work with polished, branded quotes that convert into invoices the moment they're accepted.",
                bullets: [
                    'Custom-branded PDF quotes',
                    'One-click convert to invoice',
                    'Track sent, viewed and accepted',
                ],
            ),
            Feature::OnlinePayments => new FeatureCopy(
                icon: 'tabler:credit-card',
                headline: 'Get paid online',
                description: 'Add a Pay Now button to every invoice using your own Stripe or PayPal keys — you keep the merchant relationship.',
                bullets: [
                    'Stripe, PayPal and other Payum gateways',
                    'Bring your own payment keys',
                    'Auto-marks invoices paid on settlement',
                ],
            ),
            Feature::RecurringInvoices => new FeatureCopy(
                icon: 'tabler:rotate-clockwise',
                headline: 'Recurring invoices on autopilot',
                description: 'Set it once and get paid every month. Recurring billing handles retainers, subscriptions and any repeating work.',
                bullets: [
                    'Daily, weekly, monthly or custom schedules',
                    'Auto-send on the day they generate',
                    'Pause, resume or end anytime',
                ],
            ),
            Feature::AutomatedReminders => new FeatureCopy(
                icon: 'tabler:bell-ringing',
                headline: 'Automated payment reminders',
                description: 'Stop chasing invoices manually. Augias nudges clients on the schedule you choose until they pay.',
                bullets: [
                    'Configurable reminder cadence',
                    'Custom email copy per stage',
                    'Stops automatically on payment',
                ],
            ),
            Feature::MultiCurrency => new FeatureCopy(
                icon: 'tabler:currency-dollar',
                headline: 'Bill clients in their currency',
                description: 'Quote and invoice each client in the currency they expect, with money values handled correctly end-to-end.',
                bullets: [
                    'Per-client currency override',
                    'Accurate, no-floating-point money math',
                    'Reports normalised to your base currency',
                ],
            ),
            Feature::CustomBranding => new FeatureCopy(
                icon: 'tabler:palette',
                headline: 'Brand it as your own',
                description: 'Replace Augias branding on the client portal, PDFs and emails so every touchpoint looks like you.',
                bullets: [
                    'Custom logo on quotes, invoices and emails',
                    'Hide "Powered by Augias"',
                    'Branded client-portal experience',
                ],
            ),
            Feature::RestApiAccess => new FeatureCopy(
                icon: 'tabler:plug-connected',
                headline: 'Programmatic access via REST API',
                description: 'Wire Augias into your stack — sync clients, push invoices, automate billing from anywhere.',
                bullets: [
                    'Full REST API (JSON-LD, JSON, JSON:API, XML)',
                    'API tokens with revocation',
                    'Integrations: Zapier, n8n, your own code',
                ],
            ),
            Feature::SupportAccess => new FeatureCopy(
                icon: 'tabler:lifebuoy',
                headline: 'Get help from inside your books',
                description: 'Stuck on a return, a payment or a setting? Ask for help and let the team running the service look at your company, read-only, for as long as you choose.',
                bullets: [
                    'Read-only: nothing is changed, sent or exported',
                    'Access closes by itself when the time is up',
                    'Every page opened is in your access log',
                ],
            ),
            Feature::Companies => new FeatureCopy(
                icon: 'tabler:building',
                headline: 'Run several companies on one subscription',
                description: 'Open the companies you manage under the subscription you already pay for, each with its own books, clients and numbering.',
                bullets: [
                    'One bill for every company covered',
                    'Each company keeps its own data and settings',
                    'New companies are covered as you open them',
                ],
            ),
            Feature::AssistantQuestionsPerMonth => new FeatureCopy(
                icon: 'tabler:sparkles',
                headline: 'Ask your books, by voice or text',
                description: 'An assistant on every page answers questions about your figures and prepares quotes, invoices and catalogue items, each shown to you before it is made.',
                bullets: [
                    'Questions answered from your own data',
                    'Every change confirmed by you first',
                    'Processed in France, never used for training',
                ],
            ),
            Feature::PhotoStorage => new FeatureCopy(
                icon: 'tabler:photo',
                headline: 'No room left for photos',
                description: 'Keep photographing your work. Higher plans keep more photos of your interventions.',
                bullets: [
                    'More room for photos',
                    'Photos already there stay where they are',
                    'Upgrade or downgrade anytime',
                ],
            ),
            Feature::McpAccess => new FeatureCopy(
                icon: 'tabler:robot',
                headline: 'Let AI agents work for you',
                description: 'Give Claude, Cursor or any MCP-aware agent secure access to your Augias data so they can quote, invoice and report on your behalf.',
                bullets: [
                    'Native Model Context Protocol server',
                    'OAuth-style scoped agent access',
                    'Works with Claude, Cursor, Cline and more',
                ],
            ),
            Feature::CustomDomain => new FeatureCopy(
                icon: 'tabler:world',
                headline: 'Use your own domain',
                description: 'Serve the client portal from billing.yourcompany.com instead of an Augias subdomain — the kind of polish clients notice.',
                bullets: [
                    'CNAME any domain you own',
                    'Automatic TLS certificates',
                    'Branded portal and email links',
                ],
            ),
            Feature::CustomFields => new FeatureCopy(
                icon: 'tabler:forms',
                headline: 'Capture the data that matters to you',
                description: 'Add your own fields to clients, contacts, invoices and quotes — track project codes, PO numbers or anything unique to how you bill.',
                bullets: [
                    'Custom fields on clients, contacts, invoices and quotes',
                    'Show internal-only or client-visible on PDFs',
                    'Auto-copied on recurring invoices and quote→invoice conversion',
                ],
            ),
            Feature::CustomTemplates => new FeatureCopy(
                icon: 'tabler:layout-2',
                headline: 'Stand out with designer templates',
                description: 'Pick a professionally designed template for your invoices and quotes — applied everywhere your clients see them: PDFs, emails and the client portal.',
                bullets: [
                    'A growing gallery of designer templates',
                    'One choice applies to invoices and quotes alike',
                    'Consistent across PDF, email and web view',
                ],
            ),
        };
    }
}
