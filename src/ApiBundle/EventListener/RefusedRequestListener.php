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

namespace Augias\ApiBundle\EventListener;

use Augias\CoreBundle\Exception\DocumentMustBeKept;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use function in_array;
use function str_starts_with;

/**
 * What the API refuses because of what was asked — a body that is not JSON, a
 * client that does not exist, an issued invoice to delete — is the caller's
 * mistake. Answered as such through `exception_to_status`, it was still logged
 * as critical, and the error journal wrote to the operator for each one.
 *
 * @see \Augias\ApiBundle\Tests\EventListener\RefusedRequestListenerTest
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 64)]
final class RefusedRequestListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        $exception = $event->getThrowable();

        if (! str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        if ($exception instanceof DocumentMustBeKept) {
            $event->setThrowable(new ConflictHttpException($exception->getMessage(), $exception));

            return;
        }

        if (
            $exception instanceof UnexpectedValueException
            && in_array($request->getMethod(), [Request::METHOD_POST, Request::METHOD_PUT, Request::METHOD_PATCH], true)
        ) {
            $event->setThrowable(new BadRequestHttpException($exception->getMessage(), $exception));
        }
    }
}
