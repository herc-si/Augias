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

namespace Augias\McpBundle\OAuth;

use Augias\CoreBundle\Entity\Company;
use Augias\McpBundle\Entity\ConsentGrant;
use Augias\McpBundle\Entity\OAuthClient;
use Augias\McpBundle\Repository\ConsentGrantRepository;
use Augias\UserBundle\Entity\User;
use Carbon\CarbonImmutable;

final readonly class ConsentService
{
    public function __construct(
        private ConsentGrantRepository $repository,
    ) {
    }

    /**
     * True only when the user previously ticked the "remember" checkbox for
     * this client + company + (at least) these scopes. Grants that exist
     * purely for token-binding (remember = false) do not auto-approve — the
     * user is prompted again so they can explicitly confirm each time.
     *
     * @param list<string> $requestedScopes
     */
    public function hasPriorConsent(OAuthClient $client, User $user, Company $company, array $requestedScopes): bool
    {
        $grant = $this->repository->findGrant($client, $user, $company);

        if (! $grant instanceof ConsentGrant || ! $grant->isRemember()) {
            return false;
        }

        return array_all($requestedScopes, fn ($scope) => \in_array($scope, $grant->getScopes(), true));
    }

    /**
     * Persist (or update) the consent grant. The grant is load-bearing for
     * token/refresh company binding, so it is always saved. The $remember
     * flag only controls whether {@see hasPriorConsent} returns true for
     * future authorise requests.
     *
     * @param list<string> $scopes
     */
    public function remember(OAuthClient $client, User $user, Company $company, array $scopes, bool $remember, bool $allCompanies = false): void
    {
        $grant = $this->repository->findGrant($client, $user, $company);

        if (! $grant instanceof ConsentGrant) {
            $grant = new ConsentGrant();
            $grant->setClient($client)
                ->setUser($user)
                ->setCompany($company);
        }

        $merged = array_values(array_unique([...$grant->getScopes(), ...$scopes]));
        $grant->setScopes($merged);
        $grant->setAllCompanies($allCompanies);
        // Even when nothing else changes: tokens follow the latest agreement.
        $grant->setUpdated(CarbonImmutable::now());

        // Only flip "remember" on → never off. If a user ticked remember last
        // time, we respect that; a fresh grant without the checkbox just
        // leaves the default false.
        if ($remember) {
            $grant->setRemember(true);
        }

        $this->repository->save($grant);
    }

    /**
     * The consent page was skipped: that agreement is the latest one again,
     * and the one the token follows.
     */
    public function reaffirm(OAuthClient $client, User $user, Company $company): void
    {
        $grant = $this->repository->findGrant($client, $user, $company);

        if ($grant instanceof ConsentGrant) {
            $grant->setUpdated(CarbonImmutable::now());
            $this->repository->save($grant);
        }
    }

    public function revoke(OAuthClient $client, User $user, Company $company): void
    {
        $grant = $this->repository->findGrant($client, $user, $company);

        if ($grant instanceof ConsentGrant) {
            $this->repository->remove($grant);
        }
    }
}
