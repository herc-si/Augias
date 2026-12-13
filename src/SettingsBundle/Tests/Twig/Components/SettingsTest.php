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

namespace Augias\SettingsBundle\Tests\Twig\Components;

use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\SettingsBundle\Entity\Setting;
use Augias\SettingsBundle\SystemConfig;
use Augias\SettingsBundle\Twig\Components\Settings;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use function preg_replace;

#[CoversClass(Settings::class)]
final class SettingsTest extends LiveComponentTest
{
    private TestLiveComponent $settingsComponent;

    protected function setUp(): void
    {
        parent::setUp();

        // A new company has e-reporting on from the day it was created: a fixed
        // day, or the snapshots change every day.
        foreach ([SystemConfig::EREPORTING_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_ABROAD_SINCE_CONFIG_PATH, SystemConfig::EREPORTING_PURCHASES_ABROAD_SINCE_CONFIG_PATH] as $path) {
            self::getContainer()->get(SystemConfig::class)->set($path, '2026-12-09');
        }

        $this->settingsComponent = $this->createLiveComponent(
            name: Settings::class,
            client: $this->client,
        )->actingAs($this->getUser());
    }

    public function testChangeSection(): void
    {
        $this->ensureSessionIsSet();

        $this->settingsComponent->set('section', 'email');
        $this->assertMatchesHtmlSnapshot($this->replaceNumberingYear($this->replaceChecksum((string) $this->settingsComponent->render())));

        $this->settingsComponent->set('section', 'invoice');
        $this->assertMatchesHtmlSnapshot($this->replaceNumberingYear($this->replaceChecksum((string) $this->settingsComponent->render())));
    }

    public function testRenderComponent(): void
    {
        $html = $this->settingsComponent->render()->toString();
        $html = preg_replace('/data-content="\d+"/', 'data-content=""', $html);

        $this->assertMatchesHtmlSnapshot($this->replaceNumberingYear($this->replaceChecksum($html)));
    }

    public function testSave(): void
    {
        $this->settingsComponent->set('section', 'system');
        $this->settingsComponent->set('settings.company.currency', 'ZAR');
        $this->settingsComponent->call('save');

        $setting = self::getContainer()
            ->get('doctrine')
            ->getRepository(Setting::class)
            ->findOneBy(['key' => 'system/company/currency']);

        self::assertSame('ZAR', $setting->getValue());

        $response = $this->client->getResponse();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/settings?section=system', $response->getTargetUrl());

        $this->assertMatchesHtmlSnapshot($this->replaceNumberingYear($this->replaceChecksum((string) $this->settingsComponent->render())));
    }

    public function testInvalidSectionFallsBackToFirstSection(): void
    {
        $this->ensureSessionIsSet();

        // Reproduce production errors SOLIDINVOICE-8M / SOLIDINVOICE-8J: URL param ?section='"""""""
        // sets $this->section to a key that does not exist in getAppSettings()
        $this->settingsComponent->set('section', '\'"""""""');

        // Before fix: throws ErrorException "Undefined array key '\"\"\"\"\"\"'"
        // After fix: falls back to the first valid section and renders without crashing
        $html = (string) $this->settingsComponent->render();

        self::assertNotEmpty($html);
    }

    public function testEmptySectionFallsBackToFirstSection(): void
    {
        $this->ensureSessionIsSet();

        // Reproduce production errors SOLIDINVOICE-8J / SOLIDINVOICE-8K: URL param ?section= (empty)
        // Before fix: throws ErrorException "Undefined array key ''"
        // After fix: falls back to the first valid section and renders without crashing
        $this->settingsComponent->set('section', '');
        $html = (string) $this->settingsComponent->render();

        self::assertNotEmpty($html);
    }

    public function testSaveOnDifferentSection(): void
    {
        $this->csrfTokenManager
            ->method('isTokenValid')
            ->willReturn(true);

        $this->settingsComponent->set('section', 'invoice');

        $this->settingsComponent->set('settings.email_subject', 'invoice subject');
        $this->settingsComponent->call('save');

        $setting = self::getContainer()
            ->get('doctrine')
            ->getRepository(Setting::class)
            ->findOneBy(['key' => 'invoice/email_subject']);

        self::assertSame('invoice subject', $setting->getValue());

        $response = $this->client->getResponse();

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/settings?section=invoice', $response->getTargetUrl());

        $this->assertMatchesHtmlSnapshot($this->replaceNumberingYear($this->replaceChecksum((string) $this->settingsComponent->render())));

        $this->settingsComponent = $this->createLiveComponent(
            name: Settings::class,
            client: $this->client,
        )->actingAs($this->getUser());
        $this->settingsComponent->set('section', 'invoice');

        $this->assertMatchesHtmlSnapshot($this->replaceNumberingYear($this->replaceChecksum((string) $this->settingsComponent->render())));
    }

    /**
     * The usual markup the assistant prices with, on the quotes tab
     * (13/12/2026).
     */
    public function testTheUsualMarkupIsSetOnTheQuotesTab(): void
    {
        $this->settingsComponent->set('section', 'quote');
        $html = (string) $this->settingsComponent->render();

        self::assertStringContainsString('id="default-markup-title"', $html);
        self::assertStringContainsString('name="settings[default_markup]"', $html);

        $this->settingsComponent->set('settings.default_markup', '1.4');
        $this->settingsComponent->call('save');

        $setting = self::getContainer()
            ->get('doctrine')
            ->getRepository(Setting::class)
            ->findOneBy(['key' => 'quote/default_markup']);

        self::assertSame('1.40', $setting->getValue());
    }
}
