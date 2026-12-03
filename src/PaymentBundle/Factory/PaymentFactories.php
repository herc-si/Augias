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

namespace Augias\PaymentBundle\Factory;

use Augias\PaymentBundle\Exception\InvalidGatewayException;

/**
 * @see \Augias\PaymentBundle\Tests\Factory\PaymentFactoriesTest
 */
class PaymentFactories
{
    /**
     * @var array<string, string>|null
     */
    private ?array $factories = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $forms = null;

    /**
     * @param array<string, string> $factories
     */
    public function setGatewayFactories(array $factories): void
    {
        $this->factories = $factories;
    }

    /**
     * @param array<string, string> $gateForms
     */
    public function setGatewayForms(array $gateForms): void
    {
        $this->forms = $gateForms;
    }

    /**
     * @return array<string, string>|null
     */
    public function getFactories(?string $type = null): ?array
    {
        if (null === $type) {
            return $this->factories;
        }

        return array_filter(
            $this->factories,
            static fn ($factory): bool => $type === $factory
        );
    }

    public function getForm(string $gateway): ?string
    {
        return $this->forms[$gateway] ?? null;
    }

    /**
     * The form of the gateway built by this Payum factory. A method set up
     * from the settings is named after its label ("carte-bancaire"), so only
     * its factory leads back to the form, and Stripe Checkout's factory
     * (augias_stripe) is not named after its gateway (stripe_checkout).
     */
    public function getFormForFactory(string $factory): ?string
    {
        foreach ($this->factories ?? [] as $gateway => $gatewayFactory) {
            if ($gatewayFactory === $factory && isset($this->forms[$gateway])) {
                return $this->forms[$gateway];
            }
        }

        return null;
    }

    /**
     * @throws InvalidGatewayException
     */
    public function getFactory(string $gateway): ?string
    {
        if (isset($this->factories[$gateway])) {
            return $this->factories[$gateway];
        }

        throw new InvalidGatewayException($gateway);
    }

    public function isOffline(string $gateway): bool
    {
        return (isset($this->factories[$gateway]) && 'offline' === $this->factories[$gateway]) || 'offline' === $gateway;
    }
}
