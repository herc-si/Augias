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

namespace Augias\McpBundle\Action;

use Augias\CoreBundle\Entity\Company;
use Augias\McpBundle\Entity\OAuthClient;
use Augias\McpBundle\Repository\McpAccessTokenRepository;
use Augias\McpBundle\Repository\McpToolCallRepository;
use Augias\UserBundle\Entity\User;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

#[Route(path: '/profile/connected-apps', name: 'mcp_connected_apps_list', methods: ['GET'])]
final readonly class ConnectedAppsList
{
    public function __construct(
        private McpAccessTokenRepository $accessTokenRepository,
        private McpToolCallRepository $toolCalls,
        private EntityManagerInterface $entityManager,
        private Security $security,
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(): Response
    {
        $user = $this->security->getUser();

        if (! $user instanceof User) {
            return new RedirectResponse($this->urlGenerator->generate('_login_main'));
        }

        // The person's own, whichever company is open.
        $filters = $this->entityManager->getFilters();
        $filtered = $filters->isEnabled('company');

        if ($filtered) {
            $filters->suspend('company');
        }

        $tokens = $this->accessTokenRepository->createQueryBuilder('t')
            ->select('t, c, co')
            ->join('t.oauthClient', 'c')
            ->join('t.company', 'co')
            ->andWhere('t.user = :user')
            ->andWhere('t.revoked = :revoked')
            ->setParameter('user', $user->getId(), UlidType::NAME)
            ->setParameter('revoked', false)
            ->orderBy('t.created', 'DESC')
            ->getQuery()
            ->getResult();

        $calls = $this->toolCalls->latestOf($user);

        if ($filtered) {
            $filters->restore('company');
        }

        // Group by (client, company), or by client for a connection that
        // covers them all.
        /** @var array<string, array{client: OAuthClient, scopes: list<string>, company: Company, all_companies: bool, last_used: DateTimeInterface|null, token_count: int}> $byClient */
        $byClient = [];

        foreach ($tokens as $token) {
            $company = $token->getCompany();
            $groupKey = $token->getOAuthClient()->getIdentifier() . ':' . ($token->coversAllCompanies() ? '' : $company->getId()->toRfc4122());

            if (! isset($byClient[$groupKey])) {
                $byClient[$groupKey] = [
                    'client' => $token->getOAuthClient(),
                    'scopes' => $token->getScopeValues(),
                    'company' => $company,
                    'all_companies' => $token->coversAllCompanies(),
                    'last_used' => $token->getLastUsedAt() ?? $token->getCreated(),
                    'token_count' => 0,
                ];
            } else {
                $tokenLastUsed = $token->getLastUsedAt() ?? $token->getCreated();
                $current = $byClient[$groupKey]['last_used'];

                if ($tokenLastUsed !== null && ($current === null || $tokenLastUsed > $current)) {
                    $byClient[$groupKey]['last_used'] = $tokenLastUsed;
                }
            }

            ++$byClient[$groupKey]['token_count'];
        }

        return new Response(
            $this->twig->render('@AugiasMcp/ConnectedApps/index.html.twig', [
                'connected_apps' => array_values($byClient),
                'calls' => $calls,
                'several_companies' => $user->getCompanies()->count() > 1,
            ]),
        );
    }
}
