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

namespace Augias\PaymentBundle\Action;

use Augias\CoreBundle\Traits\SaveableTrait;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Event\PaymentCompleteEvent;
use Augias\PaymentBundle\Event\PaymentEvents;
use Augias\PaymentBundle\PaymentAction\Request\StatusRequest;
use Carbon\Carbon;
use DateTimeImmutable;
use Payum\Core\Model\Token;
use Payum\Core\Payum;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;

final class Done
{
    use SaveableTrait;

    public function __construct(
        private readonly Payum $payum,
        private readonly RouterInterface $router,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function __invoke(Request $request): Response | null
    {
        /** @var Token $token */
        $token = $this->payum->getHttpRequestVerifier()->verify($request);

        $paymentMethod = $this->payum->getGateway($token->getGatewayName());
        $paymentMethod->execute($status = new StatusRequest($token));

        /** @var Payment $payment */
        $payment = $status->getFirstModel();

        // Already through here: a second visit (the back button, the address
        // opened again) redated the payment and paid the paid invoice again,
        // which failed. It now only goes back to where the first one went.
        if (! $payment->getCompleted() instanceof DateTimeImmutable) {
            $payment->setStatus(PaymentStatus::from((string) $status->getValue()));
            $payment->setCompleted(Carbon::now());

            $this->save($payment);

            $event = new PaymentCompleteEvent($payment);
            $this->eventDispatcher->dispatch($event, PaymentEvents::PAYMENT_COMPLETE);

            if (($response = $event->getResponse()) instanceof Response) {
                return $response;
            }
        }

        try {
            $isAuthenticated = $this->authorization->isGranted('IS_AUTHENTICATED_REMEMBERED');
        } catch (AuthenticationCredentialsNotFoundException) {
            $isAuthenticated = false;
        }

        if (! $isAuthenticated && ($invoice = $payment->getInvoice()) instanceof Invoice) {
            return new RedirectResponse(
                $this->router->generate('_view_invoice_external', ['uuid' => $invoice->getUuid()])
            );
        }

        return new RedirectResponse($this->router->generate('_payments_index'));
    }
}
