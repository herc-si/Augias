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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Augias\ApiBundle\Event\Listener\AuthenticationFailHandler;
use Augias\ApiBundle\Event\Listener\AuthenticationSuccessHandler;
use Augias\ApiBundle\Security\ApiTokenAuthenticator;
use Augias\ApiBundle\Security\Provider\ApiTokenUserProvider;
use Augias\McpBundle\Security\McpOAuthAuthenticator;
use Augias\McpBundle\Security\McpOAuthUserProvider;
use Augias\UserBundle\Security\KeepTargetPathWhenTwoFactorRequired;
use Augias\UserBundle\Security\OAuth\OAuthAuthenticator;
use Augias\UserBundle\Security\UserChecker;
use Augias\UserBundle\Security\VerifiedUserChecker;
use SolidWorx\Platform\PlatformBundle\DependencyInjection\Extension\LoginExtension;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

// The platform's default `security` config (the `main` form-login firewall, the
// `User`/`platform_user` password hasher, remember-me, logout, login throttling
// and — when `platform.security.two_factor.enabled` is set in platform.yaml — the
// `two_factor` firewall block and the `^/2fa` access-control rules) comes from
// LoginExtension::defaultFormLoginConfig(). The app-specific settings below are
// deep-merged onto those defaults: associative arrays merge by key, scalars are
// overwritten, and sequential lists (access_control) are concatenated with the
// platform's values first.
$config = LoginExtension::defaultFormLoginConfig([
    'password_hashers' => [
        PasswordAuthenticatedUserInterface::class => [
            'algorithm' => 'auto',
        ],
    ],
    'providers' => [
        'api_token_user_provider' => [
            'id' => ApiTokenUserProvider::class,
        ],
        'mcp_oauth_user_provider' => [
            'id' => McpOAuthUserProvider::class,
        ],
    ],
    'firewalls' => [
        'assets' => [
            'pattern' => '^/(_(profiler|wdt)|css|images|js)/',
            'security' => false,
        ],
        'api_doc' => [
            'pattern' => '^/api/docs',
            'lazy' => true,
            'security' => false,
        ],
        'installation' => [
            'pattern' => '^/install',
            'security' => false,
        ],
        'api_login' => [
            'pattern' => '^/api/login',
            'stateless' => true,
            'security' => false,
            'form_login' => [
                'provider' => 'api_token_user_provider',
                'check_path' => '/api/login',
                'success_handler' => AuthenticationSuccessHandler::class,
                'failure_handler' => AuthenticationFailHandler::class,
            ],
        ],
        'api' => [
            'pattern' => '^/api',
            'stateless' => true,
            'provider' => 'api_token_user_provider',
            'user_checker' => VerifiedUserChecker::class,
            'custom_authenticators' => [ApiTokenAuthenticator::class],
        ],
        'mcp_oauth_endpoints' => [
            'pattern' => '^/oauth/(token|register|revoke)$',
            'stateless' => true,
            'security' => false,
        ],
        'mcp_well_known' => [
            'pattern' => '^/\.well-known/(oauth-authorization-server|oauth-protected-resource|mcp/server-card\.json|agent-skills/index\.json)',
            'stateless' => true,
            'security' => false,
        ],
        'api_well_known' => [
            'pattern' => '^/\.well-known/api-catalog$',
            'stateless' => true,
            'security' => false,
        ],
        'mcp' => [
            'pattern' => '^/_mcp',
            'stateless' => true,
            'provider' => 'mcp_oauth_user_provider',
            'user_checker' => VerifiedUserChecker::class,
            'custom_authenticators' => [McpOAuthAuthenticator::class],
        ],
        'main' => [
            'user_checker' => UserChecker::class,
            'custom_authenticators' => [OAuthAuthenticator::class],
            'form_login' => [
                'default_target_path' => '_select_company',
            ],
        ],
    ],
    'access_control' => [
        [
            'path' => '^(?:' .
                '/_components/SystemInstallation|' .
                '/csp-report$|' .
                '/manifest\\.webmanifest$|' .
                '/webhook/(?:lemon_squeezy|stripe)|' .
                '/view/(?:quote|invoice)/[A-Za-z0-9-]{36}(?:\.pdf)?|' .
                '/(?:login|register|register/challenge)$|' .
                '/forgot-password|' .
                '/oauth/connect|' .
                '/oauth/(token|register|revoke)$|' .
                '/\.well-known/oauth-authorization-server|' .
                '/\.well-known/oauth-protected-resource|' .
                '/\.well-known/mcp/server-card\.json$|' .
                '/\.well-known/agent-skills/index\.json$|' .
                '/\.well-known/api-catalog$|' .
                '/install|' .
                '/verify$|' .
                '/logout$|' .
                '/invite/accept/[a-zA-Z0-9-]{26}$|' .
                '/try/[1-9A-HJ-NP-Za-km-z]{20}$|' .
                '/payments/create/[a-zA-Z0-9-]{36}$|' .
                '/payment/capture/(?:.*)|' .
                '/payments/done$' .
                ')',
            'roles' => ['PUBLIC_ACCESS'],
        ],
        [
            'path' => '^/',
            'roles' => ['ROLE_USER'],
        ],
    ],
    'role_hierarchy' => [
        'ROLE_ADMIN' => [],
        'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN', 'ROLE_ALLOWED_TO_SWITCH'],
        'ROLE_CLIENT' => ['ROLE_USER'],
        'ROLE_USER' => [],
    ],
]);

// The helper seeds the platform `main` firewall first, but Symfony matches firewalls
// top-to-bottom and `main` (pattern `^/`) is the catch-all: it must be evaluated last
// so the stateless/anonymous firewalls above (assets, api, mcp, install, …) match
// first. Move it to the end while keeping every value the helper merged into it.
$firewalls = $config['security']['firewalls'];
$main = $firewalls['main'];

// Where the second factor is asked, the page someone was going to is kept
// rather than replaced by the company picker, see the handler.
if (isset($main['two_factor']) && is_array($main['two_factor'])) {
    $main['two_factor']['authentication_required_handler'] = KeepTargetPathWhenTwoFactorRequired::class;
    // And reopened after the code: the platform always leads to the default
    // page, and only this one looks at what was kept. On '/', someone with a
    // single company went to the dashboard and never saw it.
    $main['two_factor']['default_target_path'] = '_select_company';
}

unset($firewalls['main']);
$firewalls['main'] = $main;
$config['security']['firewalls'] = $firewalls;

return App::config($config);
