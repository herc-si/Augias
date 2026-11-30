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

namespace Augias\ClientBundle\Registry;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;
use function array_values;
use function hash;
use function is_array;
use function is_string;
use function mb_strlen;
use function preg_replace;
use function trim;

/**
 * French addresses as they are typed, from the Base Adresse Nationale (Rémi,
 * 30/11/2026): an address form offers them, and the one picked fills the
 * street, postcode and city instead of typing them.
 *
 * Asked of the IGN's geocoding service (Géoplateforme), to which the BAN's
 * API moved — api-adresse.data.gouv.fr was to close at the end of January
 * 2026. Free, no key. Asked from the server, as the company register is: the
 * person typing is not shown to the service, and the page's CSP stays as it
 * is. When the service does not answer, nothing is offered and the address is
 * typed as before; a failure is not kept in the cache.
 *
 * @see \Augias\ClientBundle\Tests\Registry\AddressesTest
 */
final readonly class Addresses
{
    private const string URL = 'https://data.geopf.fr/geocodage/search';

    private const int RESULTS = 5;

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Addresses matching what was typed; nothing under four characters.
     *
     * @return list<array{label: string, street: string, postcode: string, city: string}>
     */
    public function search(string $query): array
    {
        $query = trim((string) preg_replace('/\s+/', ' ', $query));

        if (mb_strlen($query) < 4 || mb_strlen($query) > 200) {
            return [];
        }

        try {
            return $this->cache->get('address_search_' . hash('xxh128', $query), function (ItemInterface $item) use ($query): array {
                $item->expiresAfter(86400);

                return $this->ask($query);
            });
        } catch (RuntimeException $e) {
            $this->logger->warning('Address service unavailable', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @return list<array{label: string, street: string, postcode: string, city: string}>
     */
    private function ask(string $query): array
    {
        try {
            $data = $this->httpClient->request('GET', self::URL, [
                'query' => ['q' => $query, 'autocomplete' => 1, 'index' => 'address', 'limit' => self::RESULTS],
                'timeout' => 3,
            ])->toArray();
        } catch (Throwable $e) {
            // Thrown on, so that the failure is not cached.
            throw new RuntimeException($e->getMessage(), 0, $e);
        }

        $addresses = [];

        foreach (is_array($data['features'] ?? null) ? $data['features'] : [] as $feature) {
            $properties = is_array($feature) && is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $street = $properties['name'] ?? null;
            $postcode = $properties['postcode'] ?? null;
            $city = $properties['city'] ?? null;

            if (! is_string($street) || ! is_string($postcode) || ! is_string($city)) {
                continue;
            }

            $label = is_string($properties['label'] ?? null) ? $properties['label'] : $street . ' ' . $postcode . ' ' . $city;
            $addresses[$label] = ['label' => $label, 'street' => $street, 'postcode' => $postcode, 'city' => $city];
        }

        return array_values($addresses);
    }
}
