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

namespace Augias\ApiBundle\Event\Listener;

use Augias\CoreBundle\Doctrine\Type\ArrayType;
use Augias\UserBundle\Entity\ApiTokenHistory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Ulid;
use Throwable;

/**
 * Writes the response's status code on the API request history.
 *
 * The history entry is made when the token is authenticated, before there is
 * a response, so its status was never set and every row of the token's history
 * showed "-" (30/09/2026). The authenticator leaves the entry on the request;
 * this completes it with whatever answered, errors and refusals included.
 *
 * @see \Augias\InvoiceBundle\Tests\Functional\Api\InvoiceTest::testARefusedRequestChangesNothing
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -1024)]
final readonly class RecordApiResponseStatusListener
{
    public const string REQUEST_ATTRIBUTE = '_api_token_history';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $history = $event->getRequest()->attributes->get(self::REQUEST_ATTRIBUTE);

        if (! $history instanceof ApiTokenHistory || ! $this->entityManager->isOpen()) {
            return;
        }

        $id = $history->getId();

        if (! $id instanceof Ulid) {
            return;
        }

        $history->setStatusCode($event->getResponse()->getStatusCode());

        // The one column, written on its own. A flush here saved whatever the
        // request had left behind once refused: a change answered 422 was kept
        // all the same, and deleting an issued invoice, answered 409, took its
        // lines away (trial of 27/12/2026).
        try {
            $this->entityManager->getConnection()->update(
                ApiTokenHistory::TABLE_NAME,
                ['requestData' => $history->getRequestData()],
                ['id' => $id],
                ['requestData' => ArrayType::NAME, 'id' => UlidType::NAME],
            );
        } catch (Throwable) {
            // The history is a courtesy to the token's owner: failing to
            // complete it must not turn an answered request into an error.
        }
    }
}
