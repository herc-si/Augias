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

namespace Augias\SaasBundle\Action;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\SaasBundle\Subscription\CompanyHandoverNotifier;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Manager\MembershipManager;
use Augias\UserBundle\Repository\MembershipRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;

/**
 * The manager of a company whose agency stopped paying becomes its owner, to
 * put it on a plan of their own. The agency stays on as an administrator; it is
 * told, and so are the other administrators.
 *
 * @see \Augias\SaasBundle\Tests\Functional\CompanyHandoverTest
 */
final class TakeOverCompanyAction extends AbstractController
{
    public function __construct(
        private readonly CoveredSubscriptionProvider $coverage,
        private readonly CompanyRepository $companyRepository,
        private readonly CompanySelector $companySelector,
        private readonly MembershipRepository $memberships,
        private readonly MembershipManager $manager,
        private readonly CompanyHandoverNotifier $notifier,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('take_over_company', (string) $request->request->get('_token', ''))) {
            $this->addFlash('error', 'saas.flash.invalid_token');

            return $this->redirectToRoute('billing_index');
        }

        $companyId = $this->companySelector->getCompany();
        $company = $companyId instanceof Ulid ? $this->companyRepository->find($companyId) : null;
        $user = $this->getUser();

        if (! $company instanceof Company || ! $user instanceof User || ! $this->coverage->mayTakeOver($company, $user)) {
            $this->addFlash('error', 'saas.flash.take_over_unavailable');

            return $this->redirectToRoute('billing_index');
        }

        $owner = $this->memberships->ownersOf($company)[0] ?? null;
        $member = $this->memberships->findOne($user, $company);

        if (! $owner instanceof Membership || ! $member instanceof Membership) {
            $this->addFlash('error', 'saas.flash.take_over_unavailable');

            return $this->redirectToRoute('billing_index');
        }

        $this->manager->transferOwnership($owner, $member);
        $this->notifier->takenOver($company, $owner->getUser(), $user);
        $this->addFlash('success', 'saas.flash.taken_over');

        return $this->redirectToRoute('saas_subscription_plans');
    }
}
