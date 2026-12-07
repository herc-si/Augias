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

use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\PaymentAction\Request\StatusRequest;
use Payum\Core\Action\ActionInterface;
use Payum\Core\Exception\RequestNotSupportedException;

/**
 * What {@see PayPalCaptureAction} read from PayPal, as the payment's status.
 *
 * @see \Augias\PaymentBundle\Tests\PayPal\PayPalCaptureActionTest
 */
final class PayPalStatusAction implements ActionInterface
{
    /**
     * @param StatusRequest $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        $payment = $request->getModel();
        $details = $payment instanceof Payment ? PayPalOutcome::detailsOf($payment) : [];

        match (PayPalOutcome::tryFrom((string) ($details[PayPalOutcome::DETAIL_STATUS] ?? ''))) {
            PayPalOutcome::Captured => $request->markCaptured(),
            PayPalOutcome::Pending => $request->markPending(),
            PayPalOutcome::Cancelled => $request->markCanceled(),
            PayPalOutcome::Failed => $request->markFailed(),
            null => $request->markNew(),
        };
    }

    public function supports($request): bool
    {
        return $request instanceof StatusRequest && $request->getModel() instanceof Payment;
    }
}
