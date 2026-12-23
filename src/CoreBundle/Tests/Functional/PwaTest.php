<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\CoreBundle\Tests\Functional;

use const JSON_THROW_ON_ERROR;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;
use function file_exists;
use function file_get_contents;
use function getimagesize;
use function json_decode;
use function substr_count;

/**
 * What makes Augias installable as an app: a manifest with icons that exist,
 * and a service worker that the pages register. Chrome's own verdict was
 * checked by hand (no installability error); this keeps the pieces in place.
 */
#[Group('functional')]
final class PwaTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    public function testTheManifestPointsAtIconsThatExist(): void
    {
        $public = self::getContainer()->getParameter('kernel.project_dir') . '/public';
        $manifest = $this->manifest();

        self::assertSame('Augias', $manifest['name']);
        self::assertSame('Augias', $manifest['short_name']);
        self::assertSame('standalone', $manifest['display']);
        self::assertSame('/', $manifest['start_url']);

        $purposes = [];

        foreach ($manifest['icons'] as $icon) {
            self::assertFileExists($public . $icon['src']);
            $size = getimagesize($public . $icon['src']);
            self::assertIsArray($size);
            self::assertSame($icon['sizes'], $size[0] . 'x' . $size[1]);
            $purposes[$icon['purpose'] . ' ' . $icon['sizes']] = true;
        }

        // What Chrome asks for, and what Android crops to its own shape.
        self::assertArrayHasKey('any 192x192', $purposes);
        self::assertArrayHasKey('any 512x512', $purposes);
        self::assertArrayHasKey('maskable 512x512', $purposes);

        self::assertTrue(file_exists($public . '/sw.js') && file_exists($public . '/offline.html'));
    }

    /**
     * Installed from the test server and from the pre-production one, both
     * apps were "Augias" on the phone (Rémi, 11/12/2026): the instance's
     * label is in the name.
     */
    public function testALabelledInstanceInstallsUnderItsLabel(): void
    {
        $_SERVER['AUGIAS_INSTANCE_LABEL'] = $_ENV['AUGIAS_INSTANCE_LABEL'] = 'TEST';

        try {
            $manifest = $this->manifest();
        } finally {
            unset($_SERVER['AUGIAS_INSTANCE_LABEL'], $_ENV['AUGIAS_INSTANCE_LABEL']);
        }

        self::assertSame('Augias TEST', $manifest['name']);
        self::assertSame('Augias TEST', $manifest['short_name']);
        self::assertSame('/', $manifest['id']);
    }

    public function testEveryPageLinksTheManifestAndRegistersTheWorker(): void
    {
        $this->browser()
            ->visit('/login')
            ->assertSuccessful()
            ->assertSeeElement('link[rel="manifest"][href="/manifest.webmanifest"]')
            ->assertSeeElement('link[rel="apple-touch-icon"]')
            ->assertSeeElement('script[src*="/app."]');

        // Registered from the bundle every page loads: the CSP refuses inline scripts.
        $entry = (string) file_get_contents(self::getContainer()->getParameter('kernel.project_dir') . '/assets/app.ts');
        self::assertStringContainsString("navigator.serviceWorker.register('/sw.js')", $entry);
    }

    /**
     * Nothing a company owns is kept on the phone: the worker caches its
     * offline page and one icon, never a page.
     */
    public function testTheWorkerCachesNoPage(): void
    {
        $worker = (string) file_get_contents(self::getContainer()->getParameter('kernel.project_dir') . '/public/sw.js');

        self::assertStringContainsString("[OFFLINE, '/icons/icon-192.png'].map(", $worker);
        self::assertSame(1, substr_count($worker, 'cache.add'));
        self::assertStringNotContainsString('cache.put', $worker);
    }

    /**
     * A form whose answer is lost may have been recorded: the offline page and
     * its "Try again" would send it once more.
     */
    public function testTheWorkerLeavesFormsToTheBrowser(): void
    {
        $worker = (string) file_get_contents(self::getContainer()->getParameter('kernel.project_dir') . '/public/sw.js');

        self::assertStringContainsString("event.request.mode !== 'navigate' || event.request.method !== 'GET'", $worker);
    }

    /**
     * Firefox stops the previous worker as soon as the new one takes over, and
     * cuts the page it was passing on: seen in pre-production on 23/12/2026,
     * then reproduced three times out of three.
     */
    public function testANewWorkerDoesNotReplaceTheOneInUse(): void
    {
        $worker = (string) file_get_contents(self::getContainer()->getParameter('kernel.project_dir') . '/public/sw.js');

        self::assertStringNotContainsString('self.skipWaiting', $worker);
    }

    /**
     * Asked without signing in, as a phone does.
     *
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request('GET', '/manifest.webmanifest');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/manifest+json');

        $manifest = json_decode((string) $client->getResponse()->getContent(), true, 8, JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);

        /** @var array<string, mixed> $manifest */
        return $manifest;
    }
}
