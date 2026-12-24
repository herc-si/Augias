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

namespace Augias\PaymentBundle\Action\StripeConnect;

use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Stripe\StripeConnectException;
use Augias\PaymentBundle\Stripe\StripeConnector;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where Stripe sends the user back, whether they finished or left half-way:
 * the address says nothing, so the account itself is asked. Also the « Check
 * again » link while Stripe is verifying it.
 *
 * @see \Augias\PaymentBundle\Tests\Functional\StripeConnectTest
 */
final class Back extends AbstractController
{
    public function __construct(
        private readonly StripeConnector $connector,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(): Response
    {
        $method = $this->connector->method();

        if (! $this->connector->isAvailable() || ! $method instanceof PaymentMethod || StripeConnector::accountOf($method) === null) {
            return $this->redirectToRoute('_payment_settings_index');
        }

        try {
            if ($this->connector->refresh($method)) {
                $this->addFlash('success', 'payment.stripe_connect.flash.ready');
            } else {
                $this->addFlash('warning', 'payment.stripe_connect.flash.pending');
            }
        } catch (StripeConnectException $e) {
            $this->logger->error('The Stripe account could not be read.', ['exception' => $e]);
            $this->addFlash('danger', 'payment.stripe_connect.flash.failed');
        }

        return $this->redirectToRoute('_payment_settings_index', ['selectedGateway' => StripeConnector::GATEWAY_NAME]);
    }
}
