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

namespace Augias\PaymentBundle\Stripe;

use Override;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\GatewayFactory;

/**
 * Stripe Checkout as it is today: a payment page hosted by Stripe, reached
 * through a Checkout Session, with 3-D Secure where the bank asks for it.
 *
 * It replaces payum/stripe, whose "Checkout" was the legacy checkout.js
 * popup and its charges, without strong customer authentication: most cards
 * issued in Europe were declined (03/12/2026). The actions that do the work
 * are services, tagged for this factory ({@see StripeCaptureAction},
 * {@see StripeStatusAction}).
 */
final class StripeGatewayFactory extends GatewayFactory
{
    public const string NAME = 'augias_stripe';

    #[Override]
    protected function populateConfig(ArrayObject $config): void
    {
        $config->defaults([
            'payum.factory_name' => self::NAME,
            'payum.factory_title' => 'Stripe',
        ]);

        if (false == $config['payum.api']) {
            $config['payum.default_options'] = ['secret_key' => '', StripeConnector::CONFIG_ACCOUNT => ''];
            $config->defaults($config['payum.default_options']);
            $config['payum.required_options'] = ['secret_key'];
            $config['payum.api'] = static function (ArrayObject $config): StripeKeys {
                if ((string) $config[StripeConnector::CONFIG_ACCOUNT] !== '') {
                    return new StripeKeys('', (string) $config[StripeConnector::CONFIG_ACCOUNT]);
                }

                $config->validateNotEmpty($config['payum.required_options']);

                return new StripeKeys((string) $config['secret_key']);
            };
        }
    }
}
