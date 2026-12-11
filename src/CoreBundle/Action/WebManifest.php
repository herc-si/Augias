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

namespace Augias\CoreBundle\Action;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use function trim;

/**
 * The web app manifest: what a phone installs, and under which name.
 *
 * Written here rather than kept as a file, so that the name says which
 * instance it is: installed from the test server and from the pre-production
 * one, both were "Augias" on the phone (Rémi, 11/12/2026). With
 * AUGIAS_INSTANCE_LABEL set, the app is "Augias TEST".
 *
 * The operator console builds its own from document(), under its own name and
 * path, so that it is a separate app.
 *
 * @see \Augias\CoreBundle\Tests\Functional\PwaTest
 */
final readonly class WebManifest
{
    public function __construct(
        #[Autowire(env: 'default::AUGIAS_INSTANCE_LABEL')]
        private ?string $label = null,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $label = trim((string) $this->label);
        $name = $label === '' ? 'Augias' : 'Augias ' . $label;

        return self::response(self::document($name, $name, 'Facturation et comptabilité', '/'));
    }

    /**
     * @param string $shortName what the phone writes under the icon: a dozen
     *                          characters at most before it is cut
     * @param string      $scope     the path the app covers, with a trailing
     *                               slash: what tells it from another app of
     *                               the same server
     * @param string|null $startUrl  where it opens, the scope itself if null
     *
     * @return array<string, mixed>
     */
    public static function document(string $name, string $shortName, string $description, string $scope, ?string $startUrl = null): array
    {
        return [
            'name' => $name,
            'short_name' => $shortName,
            'description' => $description,
            'id' => $scope,
            'start_url' => $startUrl ?? $scope,
            'scope' => $scope,
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#ffffff',
            'theme_color' => '#1e4976',
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $document
     */
    public static function response(array $document): JsonResponse
    {
        $response = new JsonResponse($document);
        $response->setEncodingOptions($response->getEncodingOptions() | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $response->headers->set('Content-Type', 'application/manifest+json');
        // Read again within the day: a renamed instance is renamed on the phone too.
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }
}
