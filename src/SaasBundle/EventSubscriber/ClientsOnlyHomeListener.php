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

namespace Augias\SaasBundle\EventSubscriber;

use Augias\UserBundle\Security\CompanyAccess;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The dashboard of a company only there to pay is the list of the companies
 * its owner looks after. After RequestListener, which has its say first about
 * a subscription that ended.
 *
 * @see \Augias\SaasBundle\Tests\Functional\ClientsOnlyCompanyTest
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: -10)]
final readonly class ClientsOnlyHomeListener
{
    public function __construct(
        private CompanyAccess $access,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if ($event->isMainRequest() && $event->getRequest()->attributes->get('_route') === '_dashboard' && $this->access->isClientsOnly()) {
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate('saas_client_companies')));
        }
    }
}
