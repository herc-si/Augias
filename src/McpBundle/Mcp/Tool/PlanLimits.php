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

namespace Augias\McpBundle\Mcp\Tool;

use Augias\CoreBundle\Contracts\EmailVerificationGateInterface;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\SaasBundle\Feature\Feature;
use Mcp\Exception\ToolCallException;
use Psr\Clock\ClockInterface;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use function array_filter;
use function array_values;
use function sprintf;

/**
 * The limits the screens apply before creating or sending a document, applied
 * to the tools too: a plan's monthly invoice count, the features it leaves out,
 * and the verified address asked for before anything is emailed. On a
 * self-hosted instance the gates let everything through.
 *
 * What a plan leaves out is said with where to change plan.
 *
 * @see \Augias\McpBundle\Tests\Mcp\Tool\PlanLimitsTest
 */
final readonly class PlanLimits
{
    /** What a plan has or has not, and a person may ask for; the custom domain is no longer sold. */
    private const array FEATURES = [
        Feature::Quotes,
        Feature::OnlinePayments,
        Feature::RecurringInvoices,
        Feature::AutomatedReminders,
        Feature::MultiCurrency,
        Feature::CustomBranding,
        Feature::CustomTemplates,
        Feature::CustomFields,
        Feature::RestApiAccess,
        Feature::McpAccess,
        Feature::SupportAccess,
    ];

    public function __construct(
        private FeatureGate $featureGate,
        private InvoiceRepository $invoiceRepository,
        private ClockInterface $clock,
        private EmailVerificationGateInterface $emailVerificationGate,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function assertCanCreateInvoice(): void
    {
        if (! $this->featureGate->canUse(
            Feature::InvoicesPerMonth->value,
            $this->invoiceRepository->countCreatedInMonth($this->clock->now()),
        )) {
            throw new ToolCallException('The monthly invoice limit of the current plan is reached. Upgrade the plan in Augias to create more invoices this month.' . $this->seePlans());
        }
    }

    public function assertFeature(Feature $feature, string $what): void
    {
        if (! $this->featureGate->isEnabled($feature->value)) {
            throw new ToolCallException(sprintf('%s are not included in the current plan. Upgrade the plan in Augias to use them.', $what) . $this->seePlans());
        }
    }

    /**
     * The features the current plan leaves out.
     *
     * @return list<Feature>
     */
    public function missingFeatures(): array
    {
        return array_values(array_filter(self::FEATURES, fn (Feature $feature): bool => ! $this->featureGate->isEnabled($feature->value)));
    }

    /**
     * Where to change plan; null on a self-hosted instance, which has none.
     */
    public function plansUrl(): ?string
    {
        try {
            return $this->urls->generate('saas_subscription_plans', [], UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    /**
     * To add after a refusal that a plan is the reason for.
     */
    public function seePlans(): string
    {
        $url = $this->plansUrl();

        return $url === null ? '' : ' Give the person this link to the plans: ' . $url;
    }

    public function assertCanSend(): void
    {
        if ($this->emailVerificationGate->isGated()) {
            throw new ToolCallException('The email address of this account is not verified yet. Verify it in Augias before sending documents.');
        }
    }
}
