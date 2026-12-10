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

namespace Augias\CoreBundle\Tests\Action;

use Augias\CoreBundle\Action\CspReport;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\HttpFoundation\Request;
use function str_repeat;

final class CspReportTest extends TestCase
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $logged = [];

    public function testAReportUriReportIsLoggedWithoutTheQueryString(): void
    {
        $response = $this->send('{"csp-report":{"document-uri":"https://augias.test/view/invoice/x?token=secret","effective-directive":"script-src-elem","blocked-uri":"inline","source-file":"https://augias.test/x","line-number":12,"original-policy":"default-src \'self\'"}}');

        self::assertSame(204, $response->getStatusCode());
        self::assertSame([['document-uri' => '/view/invoice/x', 'effective-directive' => 'script-src-elem', 'blocked-uri' => 'inline', 'source-file' => 'https://augias.test/x', 'line-number' => '12']], $this->logged);
    }

    public function testReportingApiBatchesAreLoggedOneByOne(): void
    {
        $this->send('[{"type":"csp-violation","body":{"documentURL":"https://augias.test/a","effectiveDirective":"script-src-elem"}},{"type":"csp-violation","body":{"documentURL":"https://augias.test/b","effectiveDirective":"script-src-attr"}}]');

        self::assertSame([['documentURL' => '/a', 'effectiveDirective' => 'script-src-elem'], ['documentURL' => '/b', 'effectiveDirective' => 'script-src-attr']], $this->logged);
    }

    public function testGarbageAndOversizedBodiesAreIgnored(): void
    {
        self::assertSame(204, $this->send('not json')->getStatusCode());
        self::assertSame(204, $this->send('"a string"')->getStatusCode());
        self::assertSame(204, $this->send('{"csp-report":{"blocked-uri":"' . str_repeat('a', 20_000) . '"}}')->getStatusCode());

        self::assertSame([], $this->logged);
    }

    private function send(string $body): \Symfony\Component\HttpFoundation\Response
    {
        $logger = new class() extends AbstractLogger {
            /**
             * @var list<array<string, mixed>>
             */
            public array $logged = [];

            /**
             * @param array<string, mixed> $context
             */
            public function log(mixed $level, string | Stringable $message, array $context = []): void
            {
                $this->logged[] = $context;
            }
        };

        $response = new CspReport($logger)(Request::create('/csp-report', 'POST', content: $body));
        $this->logged = [...$this->logged, ...$logger->logged];

        return $response;
    }
}
