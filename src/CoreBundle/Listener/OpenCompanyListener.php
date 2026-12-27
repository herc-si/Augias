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

namespace Augias\CoreBundle\Listener;

use Augias\CoreBundle\Company\CompanySelector;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Ulid;
use Twig\Environment;
use function is_string;

/**
 * Refuses what a page sends for a company that is no longer the one open.
 *
 * The session has one company open, whatever the number of tabs. A client
 * typed in the tab of one company was saved in the company opened since in
 * another tab, without a word (trial of 27/12/2026). A page now names its
 * company in what it sends (assets/open-company.ts); nothing is saved when it
 * is not the one open. A request that names none is left alone.
 *
 * Runs right after {@see CompanyEventSubscriber}, which opens the company.
 *
 * @see \Augias\CoreBundle\Tests\Functional\OpenCompanyTest
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 6)]
final readonly class OpenCompanyListener
{
    public const string HEADER = 'X-Augias-Company';

    public const string FIELD = '_open_company';

    public function __construct(
        private CompanySelector $companySelector,
        private Environment $twig,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (! $event->isMainRequest() || $request->isMethodSafe()) {
            return;
        }

        $header = $request->headers->get(self::HEADER);
        $field = $request->request->all()[self::FIELD] ?? null;
        // Not a field of the form that was sent.
        $request->request->remove(self::FIELD);

        $named = $header ?? $field;
        $open = $this->companySelector->getCompany();

        if (! is_string($named) || ! Ulid::isValid($named) || ! $open instanceof Ulid || $open->equals(Ulid::fromString($named))) {
            return;
        }

        $event->setResponse(new Response(
            $header === null ? $this->twig->render('@AugiasCore/Company/changed.html.twig') : '',
            Response::HTTP_CONFLICT,
            [self::HEADER => (string) $open],
        ));
    }
}
