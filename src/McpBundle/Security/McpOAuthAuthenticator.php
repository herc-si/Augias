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

namespace Augias\McpBundle\Security;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\McpBundle\Entity\McpAccessToken;
use Augias\McpBundle\Mcp\CompanyChoiceHandler;
use Augias\McpBundle\Mcp\JsonRpcMessages;
use Augias\McpBundle\OAuth\ServerFactoryInterface;
use Augias\McpBundle\Repository\McpAccessTokenRepository;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Factory\Psr17Factory;
use SensitiveParameter;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Uid\Ulid;
use function in_array;
use function is_array;
use function is_string;

/**
 * Bearer tokens on /_mcp. Every 401 names where the OAuth metadata is
 * (`WWW-Authenticate: Bearer resource_metadata=…`), as the MCP authorization
 * spec requires: a client that receives a 401 without it does not know where
 * to sign in, and stops there.
 */
final class McpOAuthAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public const string ATTR_ACCESS_TOKEN_ID = 'mcp_oauth_access_token_id';

    public const string ATTR_ACCESS_TOKEN = 'mcp_oauth_access_token';

    public const string ATTR_SCOPES = 'mcp_oauth_scopes';

    public const string ATTR_COMPANY_ID = 'mcp_oauth_company_id';

    /** The companies the assistant may choose from, when there are several. */
    public const string ATTR_COMPANIES = 'mcp_oauth_companies';

    private readonly PsrHttpFactory $psrHttpFactory;

    public function __construct(
        private readonly ServerFactoryInterface $serverFactory,
        private readonly McpAccessTokenRepository $accessTokenRepository,
        private readonly CompanySelector $companySelector,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly ReachableCompanies $reachableCompanies,
        Psr17Factory $psr17Factory = new Psr17Factory(),
    ) {
        $this->psrHttpFactory = new PsrHttpFactory($psr17Factory, $psr17Factory, $psr17Factory, $psr17Factory);
    }

    public function supports(Request $request): bool
    {
        return $request->headers->has('Authorization')
            && str_starts_with((string) $request->headers->get('Authorization'), 'Bearer ');
    }

    public function authenticate(Request $request): Passport
    {
        $psrRequest = $this->psrHttpFactory->createRequest($request);

        try {
            $validatedRequest = $this->serverFactory
                ->createResourceServer()
                ->validateAuthenticatedRequest($psrRequest);
        } catch (OAuthServerException $exception) {
            throw new CustomUserMessageAuthenticationException($exception->getMessage(), [], $exception->getCode(), $exception);
        }

        $jti = $validatedRequest->getAttribute('oauth_access_token_id');
        $userId = $validatedRequest->getAttribute('oauth_user_id');
        $scopes = $validatedRequest->getAttribute('oauth_scopes');

        if (! \is_string($jti) || $jti === '') {
            throw new CustomUserMessageAuthenticationException('Invalid access token: missing identifier.');
        }

        if (! \is_string($userId) || $userId === '') {
            throw new CustomUserMessageAuthenticationException('Invalid access token: missing user.');
        }

        $token = $this->accessTokenRepository->findByJti($jti);

        if (! $token instanceof McpAccessToken || $token->isRevoked()) {
            throw new CustomUserMessageAuthenticationException('Access token revoked or not found.');
        }

        $company = $token->coversAllCompanies() ? $this->companyAsked($request, $token) : $token->getCompany();

        if (! $company instanceof Company || ! $token->getUser()->getCompanies()->contains($company)) {
            throw new CustomUserMessageAuthenticationException('User no longer has access to the company this token was issued for.');
        }

        $request->attributes->set(self::ATTR_ACCESS_TOKEN_ID, $jti);
        $request->attributes->set(self::ATTR_ACCESS_TOKEN, $token);
        $request->attributes->set(self::ATTR_SCOPES, \is_array($scopes) ? $scopes : []);
        $request->attributes->set(self::ATTR_COMPANY_ID, $company->getId()->toRfc4122());

        return new SelfValidatingPassport(new UserBadge($userId));
    }

    public function onAuthenticationSuccess(Request $request, #[SensitiveParameter] TokenInterface $token, string $firewallName): ?Response
    {
        $accessToken = $request->attributes->get(self::ATTR_ACCESS_TOKEN);

        if (! $accessToken instanceof McpAccessToken) {
            return null;
        }

        $this->companySelector->switchCompany(Ulid::fromString((string) $request->attributes->get(self::ATTR_COMPANY_ID)));

        $this->accessTokenRepository->touch($accessToken);

        $decision = new AccessDecision();

        if (! $this->authorizationChecker->isGranted(Attribute::ACCESS, null, $decision)) {
            return $this->buildAccessDeniedResponse($this->extractReason($decision));
        }

        return null;
    }

    /**
     * The company the request is for, on a connection that covers them all:
     * the one its tool call names, otherwise the one it was made from. Chosen
     * here, before anything is read, so that all the rest works as if the
     * token were that company's; a call that names none, or an unknown one,
     * is refused in {@see CompanyChoiceHandler} and touches nothing.
     */
    private function companyAsked(Request $request, #[SensitiveParameter] McpAccessToken $token): ?Company
    {
        $companies = $this->reachableCompanies->of($token->getUser());
        $home = $token->getCompany();

        // None left with MCP: let the access check say why, on the first of
        // theirs.
        if ([] === $companies) {
            $all = $token->getUser()->getCompanies();

            return $all->contains($home) ? $home : ($all->first() ?: null);
        }

        $request->attributes->set(self::ATTR_COMPANIES, $companies);

        foreach (JsonRpcMessages::of($request->getContent()) as $message) {
            $arguments = is_array($message['params'] ?? null) ? $message['params']['arguments'] ?? null : null;
            $name = 'tools/call' === ($message['method'] ?? null) && is_array($arguments) ? $arguments[CompanyChoiceHandler::ARGUMENT] ?? null : null;
            $named = is_string($name) ? $this->reachableCompanies->named($companies, $name) : null;

            if ($named instanceof Company) {
                return $named;
            }
        }

        return in_array($home, $companies, true) ? $home : $companies[0];
    }

    /**
     * No token at all: the first request of every client.
     */
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(
            ['error' => 'unauthorized', 'error_description' => 'Authentication required.'],
            Response::HTTP_UNAUTHORIZED,
            ['WWW-Authenticate' => sprintf('Bearer resource_metadata="%s", scope="%s"', self::resourceMetadata($request), implode(' ', McpScope::values()))],
        );
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $response = $this->buildErrorResponse('invalid_token', $exception->getMessage(), Response::HTTP_UNAUTHORIZED);
        $response->headers->set('WWW-Authenticate', sprintf('%s, resource_metadata="%s"', $response->headers->get('WWW-Authenticate'), self::resourceMetadata($request)));

        return $response;
    }

    private static function resourceMetadata(Request $request): string
    {
        return rtrim($request->getSchemeAndHttpHost() . $request->getBaseUrl(), '/') . '/.well-known/oauth-protected-resource';
    }

    private function buildAccessDeniedResponse(string $reason): Response
    {
        return $this->buildErrorResponse('access_denied', $reason, Response::HTTP_FORBIDDEN);
    }

    private function buildErrorResponse(string $error, string $message, int $statusCode): JsonResponse
    {
        // Strip CR/LF and double-quotes before interpolating into the
        // WWW-Authenticate header so upstream error text can't break the
        // header or inject additional fields.
        $headerSafeMessage = preg_replace('/[\r\n]+/', ' ', str_replace('"', "'", $message)) ?? '';

        return new JsonResponse(
            [
                'error' => $error,
                'error_description' => $message,
            ],
            $statusCode,
            [
                'WWW-Authenticate' => sprintf('Bearer error="%s", error_description="%s"', $error, $headerSafeMessage),
            ],
        );
    }

    private function extractReason(AccessDecision $decision): string
    {
        $reasons = [];

        foreach ($decision->votes as $vote) {
            foreach ($vote->reasons as $reason) {
                $reasons[] = $reason;
            }
        }

        $message = trim(implode(' ', $reasons));

        return $message === '' ? 'Access denied.' : $message;
    }
}
