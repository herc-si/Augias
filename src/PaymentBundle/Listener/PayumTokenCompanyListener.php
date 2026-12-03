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

namespace Augias\PaymentBundle\Listener;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\PaymentBundle\Entity\SecurityToken;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Ulid;
use function is_string;

/**
 * Payum finds a payment method by its gateway name alone ("stripe_checkout"),
 * and only the company filter tells one company's row from another's. On
 * Payum's own addresses (capture, notify, done) nothing set that filter: an
 * anonymous client coming back from Stripe got whichever company's method
 * came first, with that company's secret key, and a client signed in to their
 * own company got "Gateway does not exist".
 *
 * The token in the address belongs to one payment, so the payment's company
 * is selected for this request, before the firewall and before the session's
 * company is looked at. The session itself is left alone.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 9)]
final readonly class PayumTokenCompanyListener
{
    public function __construct(
        private ManagerRegistry $registry,
        private CompanySelector $companySelector,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        // Where Payum's HttpRequestVerifier reads it.
        $hash = $request->attributes->get('payum_token', $request->query->get('payum_token', $request->request->get('payum_token')));

        if (! is_string($hash) || '' === $hash) {
            return;
        }

        $previous = $this->companySelector->getCompany();

        // The token and its payment are read across companies: whichever one
        // is selected now (if any) is not necessarily the payment's.
        $this->companySelector->reset();

        $companyId = $this->companyOf($hash) ?? $previous;

        if ($companyId instanceof Ulid) {
            $this->companySelector->switchCompany($companyId);
        }
    }

    private function companyOf(string $hash): ?Ulid
    {
        $token = $this->registry->getRepository(SecurityToken::class)->find($hash);

        return $token instanceof SecurityToken ? $token->getPayment()?->getCompany()->getId() : null;
    }
}
