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

namespace Augias\PaymentBundle\Stripe;

use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\PaymentAction\Request\StatusRequest;
use Payum\Core\Action\ActionInterface;
use Payum\Core\Exception\RequestNotSupportedException;
use function is_array;

/**
 * What {@see StripeCaptureAction} read from Stripe, as the payment's status.
 *
 * @see \Augias\PaymentBundle\Tests\Stripe\StripeCaptureActionTest
 */
final class StripeStatusAction implements ActionInterface
{
    /**
     * @param StatusRequest $request
     */
    public function execute($request): void
    {
        RequestNotSupportedException::assertSupports($this, $request);

        $payment = $request->getModel();
        $details = $payment instanceof Payment && is_array($payment->getDetails()) ? $payment->getDetails() : [];

        match ($details[StripeCaptureAction::DETAIL_STATUS] ?? null) {
            StripeCaptureAction::CAPTURED => $request->markCaptured(),
            StripeCaptureAction::CANCELLED => $request->markCanceled(),
            StripeCaptureAction::FAILED => $request->markFailed(),
            default => $request->markNew(),
        };
    }

    public function supports($request): bool
    {
        return $request instanceof StatusRequest && $request->getModel() instanceof Payment;
    }
}
