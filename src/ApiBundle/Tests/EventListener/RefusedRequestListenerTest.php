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

namespace Augias\ApiBundle\Tests\EventListener;

use Augias\ApiBundle\EventListener\RefusedRequestListener;
use Augias\CoreBundle\Exception\DocumentMustBeKept;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Throwable;

/**
 * The error journal leaves out HTTP exceptions under 500: turned into one, a
 * mistake of the caller no longer writes to the operator.
 */
final class RefusedRequestListenerTest extends TestCase
{
    #[DataProvider('mistakesOfTheCaller')]
    public function testAMistakeOfTheCallerBecomesABadRequest(Throwable $mistake): void
    {
        $event = $this->event('/api/invoices', 'POST', $mistake);
        new RefusedRequestListener()($event);

        self::assertInstanceOf(BadRequestHttpException::class, $event->getThrowable());
        self::assertSame($mistake, $event->getThrowable()->getPrevious());
        self::assertSame($mistake->getMessage(), $event->getThrowable()->getMessage());
    }

    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function mistakesOfTheCaller(): iterable
    {
        yield 'a client that does not exist' => [new UnexpectedValueException('Item not found')];
        yield 'a body that is not JSON' => [new NotEncodableValueException('Syntax error')];
    }

    public function testAnIssuedDocumentToDeleteIsAConflict(): void
    {
        $refusal = new DocumentMustBeKept('Invoice FACT-1 has been issued and must be kept.', 'key');
        $event = $this->event('/api/invoices/1', 'DELETE', $refusal);
        new RefusedRequestListener()($event);

        self::assertInstanceOf(ConflictHttpException::class, $event->getThrowable());
        self::assertSame($refusal->getMessage(), $event->getThrowable()->getMessage());
    }

    #[DataProvider('failuresOfOurs')]
    public function testAFailureOfOursStaysOne(string $path, string $method, Throwable $failure): void
    {
        $event = $this->event($path, $method, $failure);
        new RefusedRequestListener()($event);

        self::assertSame($failure, $event->getThrowable());
    }

    /**
     * @return iterable<string, array{string, string, Throwable}>
     */
    public static function failuresOfOurs(): iterable
    {
        yield 'another exception' => ['/api/invoices', 'POST', new RuntimeException('broken')];
        yield 'nothing was sent to read' => ['/api/invoices', 'GET', new UnexpectedValueException('broken')];
        yield 'outside the API' => ['/invoices', 'POST', new UnexpectedValueException('broken')];
    }

    private function event(string $path, string $method, Throwable $throwable): ExceptionEvent
    {
        return new ExceptionEvent(
            self::createStub(HttpKernelInterface::class),
            Request::create($path, $method),
            HttpKernelInterface::MAIN_REQUEST,
            $throwable,
        );
    }
}
