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
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;

/**
 * The owner starts managing their own company in Augias, or stops.
 *
 * @see \Augias\SaasBundle\Tests\Functional\ClientsOnlyCompanyTest
 */
final class SwitchClientsOnlyAction extends AbstractController
{
    public function __construct(
        private readonly ClientsOnlySwitch $switch,
        private readonly CompanyRepository $companyRepository,
        private readonly CompanySelector $companySelector,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('clients_only', (string) $request->request->get('_token', ''))) {
            $this->addFlash('error', 'saas.flash.invalid_token');

            return $this->redirectToRoute('billing_index');
        }

        $companyId = $this->companySelector->getCompany();
        $company = $companyId instanceof Ulid ? $this->companyRepository->find($companyId) : null;

        // Asked again here: the page offering it may be out of date.
        if (! $company instanceof Company || ! $this->switch->switch($company)) {
            $this->addFlash('error', 'saas.clients_only.unavailable');

            return $this->redirectToRoute('billing_index');
        }

        $this->addFlash('success', $company->isClientsOnly() ? 'saas.clients_only.stopped' : 'saas.clients_only.started');

        return $this->redirectToRoute('_dashboard');
    }
}
