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

use Augias\CoreBundle\Entity\Company;
use Augias\McpBundle\Entity\McpAccessToken;
use Augias\McpBundle\Entity\OAuthClient;
use Augias\McpBundle\OAuth\KeyManager;
use Augias\McpBundle\Repository\McpAccessTokenRepository;
use Augias\McpBundle\Repository\OAuthClientRepository;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Carbon\CarbonImmutable;
use function bin2hex;
use function random_bytes;

/**
 * A real access token, signed, as Claude holds one once the member agreed.
 */
trait IssuesAccessToken
{
    /**
     * @param list<string> $scopes
     */
    private function accessToken(?User $user = null, array $scopes = ['mcp:read']): string
    {
        $container = self::getContainer();

        $user ??= UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);

        $oauthClient = new OAuthClient();
        $oauthClient->setName('Claude');
        $oauthClient->setRedirectUris(['https://claude.ai/api/mcp/auth_callback']);
        $oauthClient->setGrantTypes(['authorization_code']);
        $oauthClient->setScopes($scopes);
        $oauthClient->setTokenEndpointAuthMethod('none');
        $clients = $container->get(OAuthClientRepository::class);
        self::assertInstanceOf(OAuthClientRepository::class, $clients);
        $clients->save($oauthClient);

        $token = new McpAccessToken();
        $token->setOAuthClient($oauthClient);
        $token->setUser($user);
        // The company installed before the kernel restarted belongs to another manager.
        $company = $container->get('doctrine')->getManager()->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $token->setCompany($company);
        $token->setIdentifier('jti-host-' . bin2hex(random_bytes(8)));
        $token->setScopeValues($scopes);
        $token->setExpiresAt(CarbonImmutable::now()->addHour());
        $tokens = $container->get(McpAccessTokenRepository::class);
        self::assertInstanceOf(McpAccessTokenRepository::class, $tokens);
        $tokens->persistNewAccessToken($token);

        $keys = $container->get(KeyManager::class);
        self::assertInstanceOf(KeyManager::class, $keys);
        $keys->generate();
        $token->setPrivateKey($keys->getPrivateKey());

        return $token->toString();
    }
}
