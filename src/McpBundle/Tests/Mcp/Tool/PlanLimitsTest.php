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

namespace Augias\McpBundle\Tests\Mcp\Tool;

use Augias\CoreBundle\Contracts\EmailVerificationGateInterface;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\McpBundle\Mcp\Tool\PlanLimits;
use Augias\SaasBundle\Feature\Feature;
use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Refused because of the plan, the person is told where to change it.
 */
#[CoversClass(PlanLimits::class)]
final class PlanLimitsTest extends TestCase
{
    public function testARefusalGivesTheLinkToThePlans(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageMatches('#Quotes are not included.*https://augias\.example/subscription/plans$#');

        $this->limits([Feature::OnlinePayments])->assertFeature(Feature::Quotes, 'Quotes');
    }

    public function testTheMonthlyLimitGivesItToo(): void
    {
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageMatches('#monthly invoice limit.*https://augias\.example/subscription/plans$#');

        $this->limits([])->assertCanCreateInvoice();
    }

    public function testTheFeaturesThePlanLeavesOutAreListed(): void
    {
        $missing = $this->limits([Feature::Quotes])->missingFeatures();

        self::assertContains(Feature::AutomatedReminders, $missing);
        self::assertNotContains(Feature::Quotes, $missing);
        // No longer sold: not something to upgrade for.
        self::assertNotContains(Feature::CustomDomain, $missing);
    }

    public function testSelfHostedThereIsNoPlanToLinkTo(): void
    {
        $limits = $this->limits([], saas: false);

        self::assertNull($limits->plansUrl());
        self::assertSame('', $limits->seePlans());
    }

    /**
     * @param list<Feature> $included
     */
    private function limits(array $included, bool $saas = true): PlanLimits
    {
        $gate = $this->createStub(FeatureGate::class);
        $gate->method('isEnabled')->willReturnCallback(static fn (string $key): bool => \in_array(Feature::from($key), $included, true));
        $gate->method('canUse')->willReturn(false);

        $urls = $this->createStub(UrlGeneratorInterface::class);
        $saas
            ? $urls->method('generate')->willReturn('https://augias.example/subscription/plans')
            : $urls->method('generate')->willThrowException(new RouteNotFoundException());

        return new PlanLimits($gate, $this->createStub(InvoiceRepository::class), new MockClock('2026-12-17'), $this->createStub(EmailVerificationGateInterface::class), $urls);
    }
}
