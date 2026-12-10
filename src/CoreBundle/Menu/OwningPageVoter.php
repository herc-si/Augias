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

namespace Augias\CoreBundle\Menu;

use Knp\Menu\ItemInterface;
use Knp\Menu\Matcher\Voter\VoterInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use WeakMap;
use function array_pop;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function str_starts_with;
use function strlen;

/**
 * Makes the menu entry of a list current on the pages that belong to it:
 * `_clients_view` and `_clients_edit` under « Clients », `_tax_rates_add`
 * under « Taux de taxe ». The sidebar then stays lit, and the breadcrumb
 * of the layout leads back to that list.
 *
 * Read from the route names, which follow `_{resource}_{page}`: an entry
 * owns the routes that start with its own, less a trailing `index` or
 * `list`. When several do, the longest wins: `_settings_custom_fields_edit`
 * belongs to « Champs personnalisés », not to « Paramètres ». An entry can
 * also name routes the rule misses, under the `owns` extra.
 *
 * @see \Augias\CoreBundle\Tests\Menu\OwningPageVoterTest
 */
final class OwningPageVoter implements VoterInterface
{
    private const array LIST_PAGES = ['index', 'list'];

    /** @var WeakMap<ItemInterface, array{string, ItemInterface|null}> the owner found, by menu and route */
    private WeakMap $owners;

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
        $this->owners = new WeakMap();
    }

    public function matchItem(ItemInterface $item): ?bool
    {
        $route = $this->requestStack->getMainRequest()?->attributes->get('_route');

        if (! is_string($route) || '' === $route) {
            return null;
        }

        $root = $item->getRoot();

        if (! $this->owners->offsetExists($root) || $this->owners[$root][0] !== $route) {
            $this->owners[$root] = [$route, $this->owner($root, $route)];
        }

        return $this->owners[$root][1] === $item ? true : null;
    }

    private function owner(ItemInterface $root, string $route): ?ItemInterface
    {
        $owner = null;
        $longest = 0;

        foreach ($this->entries($root) as $item) {
            $own = $this->route($item);

            if (null === $own) {
                continue;
            }

            // An entry's own page is the route voter's: it weighs the
            // parameters too, which tell the books apart.
            if ($own === $route) {
                return null;
            }

            $owns = $item->getExtra('owns', []);

            if (is_array($owns) && in_array($route, $owns, true)) {
                return $item;
            }

            $resource = $this->resource($own);

            if (str_starts_with($route, $resource . '_') && strlen($resource) > $longest) {
                $owner = $item;
                $longest = strlen($resource);
            }
        }

        return $owner;
    }

    /**
     * @return iterable<ItemInterface>
     */
    private function entries(ItemInterface $item): iterable
    {
        foreach ($item->getChildren() as $child) {
            yield $child;
            yield from $this->entries($child);
        }
    }

    private function route(ItemInterface $item): ?string
    {
        foreach ((array) $item->getExtra('routes', []) as $route) {
            if (is_array($route) && isset($route['route']) && is_string($route['route'])) {
                return $route['route'];
            }
        }

        return null;
    }

    private function resource(string $route): string
    {
        $parts = explode('_', $route);

        if (in_array($parts[\count($parts) - 1], self::LIST_PAGES, true)) {
            array_pop($parts);
        }

        return implode('_', $parts);
    }
}
