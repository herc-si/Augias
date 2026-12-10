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

namespace Augias\CoreBundle\Tests\Functional;

use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Browsers send CSP reports without cookies: the route answers anyone.
 */
#[Group('functional')]
final class CspReportTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    public function testABrowserReportIsAcceptedWithoutSigningIn(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request('POST', '/csp-report', server: ['CONTENT_TYPE' => 'application/csp-report'], content: '{"csp-report":{"document-uri":"https://example.test/dashboard","effective-directive":"script-src-elem","blocked-uri":"inline"}}');

        self::assertResponseStatusCodeSame(204);
    }

    public function testOnlyPostIsRouted(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request('GET', '/csp-report');

        self::assertResponseStatusCodeSame(405);
    }
}
