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

namespace Augias\PaymentBundle\PayPal;

use Override;
use Payum\Core\Bridge\Spl\ArrayObject;
use Payum\Core\GatewayFactory;
use function filter_var;

/**
 * PayPal through its current API, Orders v2. Payum's own gateways speak
 * NVP/SOAP, which PayPal calls legacy, and Express Checkout, deprecated since
 * 2017. The actions that do the work are services, tagged for this factory
 * ({@see PayPalCaptureAction}, {@see PayPalStatusAction}).
 */
final class PayPalGatewayFactory extends GatewayFactory
{
    public const string NAME = 'augias_paypal';

    #[Override]
    protected function populateConfig(ArrayObject $config): void
    {
        $config->defaults([
            'payum.factory_name' => self::NAME,
            'payum.factory_title' => 'PayPal',
        ]);

        if (false == $config['payum.api']) {
            $config['payum.default_options'] = ['client_id' => '', 'client_secret' => '', 'sandbox' => false];
            $config->defaults($config['payum.default_options']);
            $config['payum.required_options'] = ['client_id', 'client_secret'];
            $config['payum.api'] = static function (ArrayObject $config): PayPalCredentials {
                $config->validateNotEmpty($config['payum.required_options']);

                return new PayPalCredentials(
                    (string) $config['client_id'],
                    (string) $config['client_secret'],
                    filter_var($config['sandbox'], FILTER_VALIDATE_BOOLEAN),
                );
            };
        }
    }
}
