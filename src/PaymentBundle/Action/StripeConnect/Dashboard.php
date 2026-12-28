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
 * Takes the user to the company's dashboard at Stripe. The address works once,
 * so it is asked for at each click. Not tied to the plan: a company whose plan
 * no longer has online payments still has money there.
 *
 * @see \Augias\PaymentBundle\Tests\Functional\StripeConnectTest
 */
final class Dashboard extends AbstractController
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
            return $this->redirect($this->connector->dashboardUrl($method));
        } catch (StripeConnectException $e) {
            $this->logger->error('The Stripe dashboard could not be opened.', ['exception' => $e]);
            $this->addFlash('danger', 'payment.stripe_connect.flash.failed');
        }

        return $this->redirectToRoute('_payment_settings_index', ['selectedGateway' => StripeConnector::GATEWAY_NAME]);
    }
}
