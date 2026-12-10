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

namespace Augias\CoreBundle\Tests\Menu;

use Augias\CoreBundle\Menu\OwningPageVoter;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(OwningPageVoter::class)]
final class OwningPageVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function pages(): iterable
    {
        yield 'a client' => ['_clients_view', 'clients'];
        yield 'a client being edited' => ['_clients_edit', 'clients'];
        yield 'a new tax rate' => ['_tax_rates_add', 'tax'];
        yield 'the longest wins' => ['_settings_custom_fields_edit', 'fields'];
        yield 'a settings page' => ['_settings_mail', 'settings'];
        yield 'named by the entry' => ['_einvoicing_incoming', 'bills'];
        yield 'nothing like it' => ['_onboarding', null];
        yield 'not a prefix of a word' => ['_clientsx_view', null];
        // Its own page is the route voter's, which weighs the parameters.
        yield 'the list itself' => ['_clients_index', null];
    }

    #[DataProvider('pages')]
    public function testThePageBelongsTo(string $route, ?string $owner): void
    {
        $menu = $this->menu();
        $voter = $this->voter($route);

        $current = [];

        foreach (['clients', 'bills', 'tax', 'settings', 'fields'] as $name) {
            if (true === $voter->matchItem($this->find($menu, $name))) {
                $current[] = $name;
            }
        }

        self::assertSame(null === $owner ? [] : [$owner], $current);
    }

    /**
     * A worker serves many requests with the same voter.
     */
    public function testFollowsTheRoute(): void
    {
        $menu = $this->menu();
        $stack = new RequestStack();
        $voter = new OwningPageVoter($stack);

        $request = new Request(attributes: ['_route' => '_clients_view']);
        $stack->push($request);
        self::assertTrue($voter->matchItem($this->find($menu, 'clients')));

        $request->attributes->set('_route', '_tax_rates_edit');
        self::assertNull($voter->matchItem($this->find($menu, 'clients')));
        self::assertTrue($voter->matchItem($this->find($menu, 'tax')));
    }

    private function menu(): ItemInterface
    {
        $factory = new MenuFactory();
        $menu = $factory->createItem('root');
        $menu->addChild('clients', ['uri' => '/clients', 'extras' => ['routes' => [['route' => '_clients_index']]]]);
        $menu->addChild('prestation')->addChild('bills', ['uri' => '/bills', 'extras' => ['owns' => ['_einvoicing_incoming'], 'routes' => [['route' => '_bills_index']]]]);
        $system = $menu->addChild('system');
        $system->addChild('tax', ['uri' => '/tax', 'extras' => ['routes' => [['route' => '_tax_rates']]]]);
        $system->addChild('settings', ['uri' => '/settings', 'extras' => ['routes' => [['route' => '_settings']]]]);
        $system->addChild('fields', ['uri' => '/fields', 'extras' => ['routes' => [['route' => '_settings_custom_fields']]]]);

        return $menu;
    }

    private function find(ItemInterface $item, string $name): ItemInterface
    {
        foreach ($item->getChildren() as $child) {
            if ($child->getName() === $name) {
                return $child;
            }

            foreach ($child->getChildren() as $grandchild) {
                if ($grandchild->getName() === $name) {
                    return $grandchild;
                }
            }
        }

        self::fail($name);
    }

    private function voter(string $route): OwningPageVoter
    {
        $stack = new RequestStack();
        $stack->push(new Request(attributes: ['_route' => $route]));

        return new OwningPageVoter($stack);
    }
}
