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

namespace Augias\PaymentBundle\Tests\Gateway;

use Augias\PaymentBundle\Gateway\GatewayCategory;
use Augias\PaymentBundle\Gateway\GatewayInfo;
use Augias\PaymentBundle\Gateway\GatewayMetadataProvider;
use Augias\PaymentBundle\PayPal\PayPalGatewayFactory;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;
use PHPUnit\Framework\TestCase;

final class GatewayMetadataProviderTest extends TestCase
{
    private GatewayMetadataProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new GatewayMetadataProvider();
    }

    public function testRecommendedOnlineGatewayHasRichMetadata(): void
    {
        $info = $this->provider->get('stripe_checkout');

        self::assertSame('stripe_checkout', $info->name);
        self::assertSame('tabler:brand-stripe', $info->icon);
        self::assertSame(GatewayCategory::Online, $info->category);
        self::assertTrue($info->recommended);
        self::assertFalse($info->legacy);
        self::assertFalse($info->isAdvanced());
        self::assertTrue($info->hasGuidance());
        self::assertNotNull($info->overview);
        self::assertNotNull($info->comparison);
        self::assertSame('https://dashboard.stripe.com/apikeys', $info->setupUrl);
    }

    public function testStripeCheckoutIsFoundByItsFactoryToo(): void
    {
        // A saved Stripe method is named after its label: only its factory
        // leads back to the gateway's description and icon.
        $info = $this->provider->get(StripeGatewayFactory::NAME);

        self::assertSame('stripe_checkout', $info->name);
        self::assertSame('tabler:brand-stripe', $this->provider->icon(StripeGatewayFactory::NAME));
    }

    public function testPayPalIsFoundByItsFactoryToo(): void
    {
        self::assertSame('paypal_checkout', $this->provider->get(PayPalGatewayFactory::NAME)->name);
        self::assertSame('tabler:brand-paypal', $this->provider->icon(PayPalGatewayFactory::NAME));
    }

    public function testSecondaryVariantIsMarkedAdvanced(): void
    {
        $info = $this->provider->get('paypal_pro_checkout');

        self::assertFalse($info->recommended);
        self::assertTrue($info->isAdvanced());
        self::assertSame(GatewayCategory::Online, $info->category);
    }

    public function testOfflineGatewayHasNoSetupUrlButHasOverview(): void
    {
        $info = $this->provider->get('cash');

        self::assertSame(GatewayCategory::Offline, $info->category);
        self::assertNull($info->setupUrl);
        self::assertNull($info->comparison);
        self::assertNotNull($info->overview);
        self::assertTrue($info->hasGuidance());
        self::assertFalse($info->isAdvanced());
    }

    public function testLegacyGatewayIsFlaggedAndDeEmphasised(): void
    {
        $info = $this->provider->get('payex');

        self::assertTrue($info->legacy);
        self::assertFalse($info->recommended);
        self::assertFalse($info->isAdvanced());
    }

    public function testUnknownGatewayFallsBackToGenericMetadata(): void
    {
        $info = $this->provider->get('my-custom-wallet');

        self::assertSame('my-custom-wallet', $info->name);
        self::assertSame('My Custom Wallet', $info->displayName);
        self::assertSame('tabler:credit-card', $info->icon);
        self::assertSame(GatewayCategory::Custom, $info->category);
        self::assertFalse($info->hasGuidance());
    }

    public function testFindReturnsNullForUnknownGateway(): void
    {
        self::assertNull($this->provider->find('my-custom-wallet'));
        self::assertInstanceOf(GatewayInfo::class, $this->provider->find('stripe_checkout'));
    }

    public function testIconIsResolvedForKnownAndUnknownGateways(): void
    {
        self::assertSame('tabler:brand-paypal', $this->provider->icon('paypal_express_checkout'));
        self::assertSame('tabler:wallet', $this->provider->icon('offline'));
        self::assertSame('tabler:credit-card', $this->provider->icon('something-else'));
    }
}
