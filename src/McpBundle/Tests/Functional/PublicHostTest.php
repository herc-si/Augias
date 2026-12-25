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

namespace Augias\McpBundle\Tests\Functional;

use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use function json_decode;

/**
 * The MCP server answers on the instance's own host name, not only on
 * localhost: the SDK's DNS rebinding protection turned every authenticated
 * request from Claude into a 403 "Invalid Host header" on preprod.
 */
#[CoversNothing]
final class PublicHostTest extends WebTestCase
{
    use EnsureApplicationInstalled;
    use IssuesAccessToken;

    public function testAnAuthenticatedClientIsServedOnThePublicHostName(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();
        $jwt = $this->accessToken();

        $client->request('POST', '/_mcp', server: [
            'HTTP_HOST' => 'app.example.org',
            'HTTPS' => 'on',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $jwt,
        ], content: '{"jsonrpc":"2.0","id":0,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"claude-ai","version":"0.1.0"}}}');

        self::assertResponseIsSuccessful();
        $body = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($body);
        self::assertSame('Augias', $body['result']['serverInfo']['name'] ?? null);
    }
}
