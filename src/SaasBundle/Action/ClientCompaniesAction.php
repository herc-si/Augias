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

namespace Augias\SaasBundle\Action;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\SaasBundle\Subscription\ClientsOnlySwitch;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;

/**
 * Home of a company only there to pay: the companies its owner looks after,
 * in place of a dashboard that would have nothing to show.
 *
 * @see \Augias\SaasBundle\Tests\Functional\ClientsOnlyCompanyTest
 */
final class ClientCompaniesAction extends AbstractController
{
    public function __construct(
        private readonly CompanyRepository $companyRepository,
        private readonly CompanySelector $companySelector,
        private readonly CoveredSubscriptionProvider $coverage,
        private readonly ClientsOnlySwitch $switch,
    ) {
    }

    public function __invoke(): Response
    {
        $companyId = $this->companySelector->getCompany();
        $company = $companyId instanceof Ulid ? $this->companyRepository->find($companyId) : null;
        $user = $this->getUser();

        if (! $company instanceof Company || ! $user instanceof User || ! $company->isClientsOnly()) {
            return $this->redirectToRoute('_dashboard');
        }

        $clients = [];
        foreach ($user->getCompanies() as $candidate) {
            if (! $candidate->getId()->equals($company->getId())) {
                $clients[] = ['company' => $candidate, 'role' => $user->getMembership($candidate)?->getRole()];
            }
        }

        $subscription = $this->coverage->getSubscriptionFor($company);

        return $this->render('@AugiasSaas/client_companies.html.twig', [
            'company' => $company,
            'clients' => $clients,
            'isOwner' => CompanyRole::Owner === $user->getMembership($company)?->getRole(),
            'hasRoom' => $this->coverage->hostWithRoomFor($user) instanceof Company,
            'placesTaken' => $this->coverage->placesTaken($company),
            'places' => $subscription instanceof Subscription ? $this->coverage->allowance($subscription->getPlan()) : null,
            'canManage' => $this->switch->canStartManaging($company),
        ]);
    }
}
