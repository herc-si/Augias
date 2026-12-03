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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Entity\SecurityToken;
use Augias\PaymentBundle\Form\Methods\StripeCheckout;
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
            // Checkout Sessions (StripeGatewayFactory): payum/stripe's
            // checkout.js and Stripe.js gateways had no 3-D Secure.
            // The only online gateway on offer for now: PayPal Express (its
            // form is kept) comes back once tried against PayPal's sandbox;
            // Klarna, Be2bill, Authorize.Net, Payex and PayPal Pro were never
            // set up or tested.
            ['name' => 'stripe_checkout', 'factory' => StripeGatewayFactory::NAME, 'form' => StripeCheckout::class],
        ],
    ],
]);
