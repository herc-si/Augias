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

use Augias\CoreBundle\Action\Configuration;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use SolidWorx\Platform\PlatformBundle\Menu\Provider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Finding one's way: the sidebar of a computer, the bar of a phone, and the
 * page the settings are listed on.
 */
#[CoversClass(Configuration::class)]
final class NavigationTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $client;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();

        $this->client = self::createClient();
        $this->client->disableReboot();

        $this->user = UserFactory::createOne(['companies' => [$this->company]]);
        $this->client->loginUser($this->user);
    }

    public function testTheInvoicesAreInSightAndLit(): void
    {
        $page = $this->client->request('GET', '/invoices/');

        self::assertResponseIsSuccessful();
        self::assertSame('/invoices/', $page->filter('.app-menu .app-menu-link[aria-current="page"]')->attr('href'));
        self::assertSame('/invoices/', $page->filter('.app-bottom-bar [aria-current="page"]')->attr('href'));
        self::assertCount(1, $page->filter('#menu-sheet a[href="/quotes/"]'));
        self::assertCount(1, $page->filter('#create-sheet a[href="/quotes/create"]'));
    }

    /**
     * Unfolded under the tiles, the list fell below the bottom of a phone.
     */
    public function testAccountingOpensInASheetOfItsOwn(): void
    {
        $page = $this->client->request('GET', '/invoices/');

        self::assertResponseIsSuccessful();
        self::assertSame(['#sheet-accounting-menu-main'], $page->filter('#menu-sheet button.app-sheet-tile[data-bs-toggle="offcanvas"]')->extract(['data-bs-target']));
        self::assertCount(1, $page->filter('#sheet-accounting-menu-main a[href="/accounting/"]'));
        self::assertCount(1, $page->filter('#sheet-accounting-menu-main button[data-bs-target="#menu-sheet"]'));
    }

    /**
     * An entry added to the settings later must not be left off the page.
     */
    public function testTheSettingsPageListsEveryEntry(): void
    {
        $page = $this->client->request('GET', '/configuration');

        self::assertResponseIsSuccessful();
        $links = $this->entries($page);

        $menu = self::getContainer()->get(Provider::class);
        self::assertInstanceOf(Provider::class, $menu);

        foreach ($menu->get('sidebar')->getChild('menu.top.system')?->getChildren() ?? [] as $name => $item) {
            // Listed tab by tab.
            if ('menu.top.settings' !== $name) {
                self::assertContains($item->getUri(), $links, $name);
            }
        }

        foreach (['system', 'design', 'email', 'invoice', 'quote', 'credit_note', 'accounting'] as $tab) {
            self::assertContains('/settings?section=' . $tab, $links);
        }

        self::assertSame('/configuration', $page->filter('.app-menu-link[aria-current="page"]')->attr('href'));
    }

    /**
     * The connection is the person's, for all their companies: it is in the
     * menu of their account, not among the settings of the company.
     */
    public function testAnAiAssistantIsLinkedFromTheAccountMenu(): void
    {
        $page = $this->client->request('GET', '/configuration');
        self::assertNotContains('/profile/connected-apps#connected-apps', $this->entries($page));
        self::assertCount(1, $page->filter('header a[href="/profile/connected-apps#connected-apps"]'));

        $page = $this->client->request('GET', '/profile/connected-apps');
        self::assertResponseIsSuccessful();
        self::assertSame('http://localhost/_mcp', $page->filter('#mcp-server-address')->attr('value'));
    }

    public function testAScreenOfTheSettingsLeadsBackToThem(): void
    {
        $page = $this->client->request('GET', '/access-log');

        self::assertResponseIsSuccessful();
        self::assertSame(['/configuration'], $page->filter('.breadcrumb a')->extract(['href']));
        self::assertSame('/configuration', $page->filter('.app-menu-link[aria-current="page"]')->attr('href'));
    }

    /**
     * Someone who only reads the documents sees no way to create one, and
     * nothing of the settings but what is theirs.
     */
    public function testARoleSeesOnlyWhatItOpens(): void
    {
        $this->giveRole(CompanyRole::Accountant);

        $page = $this->client->request('GET', '/configuration');

        self::assertResponseIsSuccessful();
        $links = $this->entries($page);
        self::assertContains('/access-log', $links);
        self::assertNotContains('/settings?section=system', $links);
        self::assertCount(0, $page->filter('#create-sheet'));
    }

    /**
     * @return list<string|null>
     */
    private function entries(Crawler $page): array
    {
        return $page->filter('.config-entry')->extract(['href']);
    }

    private function giveRole(CompanyRole $role): void
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $membership = $manager->getRepository(Membership::class)->findOneBy(['user' => $this->user, 'company' => $this->company]);
        self::assertInstanceOf(Membership::class, $membership);
        $membership->setRole($role);
        $manager->flush();
    }
}
