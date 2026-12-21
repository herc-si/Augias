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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Entity\SecurityToken;
use Augias\PaymentBundle\Form\Methods\PayPalCheckout;
use Augias\PaymentBundle\Form\Methods\StripeCheckout;
use Augias\PaymentBundle\PayPal\PayPalGatewayFactory;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;

return App::config([
    'parameters' => [
        'payum.template.layout' => '@AugiasPayment/layout.html.twig',
    ],
    'payum' => [
        'security' => [
            'token_storage' => [
                SecurityToken::class => [
                    'doctrine' => 'orm',
                ],
            ],
        ],
        'storages' => [
            Payment::class => [
                'doctrine' => 'orm',
            ],
        ],
        'dynamic_gateways' => [
            'sonata_admin' => false,
            'config_storage' => [
                PaymentMethod::class => [
                    'doctrine' => 'orm',
                ],
            ],
        ],
    ],
    'payment' => [
        'gateways' => [
            ['name' => 'credit', 'factory' => 'offline'],
            ['name' => 'custom', 'factory' => 'offline'],
            ['name' => 'cash', 'factory' => 'offline'],
            ['name' => 'bank_transfer', 'factory' => 'offline'],
            ['name' => 'check', 'factory' => 'offline'],
            // Checkout Sessions (StripeGatewayFactory): payum/stripe's
            // checkout.js and Stripe.js gateways had no 3-D Secure.
            ['name' => 'stripe_checkout', 'factory' => StripeGatewayFactory::NAME, 'form' => StripeCheckout::class],
            // Orders v2 (PayPalGatewayFactory): Payum's PayPal Express and
            // PayPal Pro speak an API PayPal calls legacy. Klarna, Be2bill,
            // Authorize.Net and Payex were never set up or tested.
            ['name' => 'paypal_checkout', 'factory' => PayPalGatewayFactory::NAME, 'form' => PayPalCheckout::class],
        ],
    ],
]);
