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

use Augias\AccountingBundle\Service\IncomeAndExpensesSetup;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Enum\CompanyWorkflow;
use Augias\CoreBundle\Form\Type\CompanyType;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\SaasBundle\Entity\TrialInvitation;
use Augias\SaasBundle\Gift\TrialInvitations;
use Augias\SaasBundle\Plan\DefaultPlanProvider;
use Augias\SaasBundle\Plan\FreePlanAllowance;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use DateInterval;
use Money\Currencies\ISOCurrencies;
use Money\Formatter\IntlMoneyFormatter;
use Money\Money;
use NumberFormatter;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Repository\PlanRepositoryInterface;
use SolidWorx\Platform\SaasBundle\Trial\TrialManagerInterface;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use function assert;

final class CreateCompany extends AbstractController
{
    public function __construct(
        private readonly Security $security,
        private readonly CompanyRepository $companyRepository,
        private readonly RouterInterface $router,
        private readonly ToggleInterface $toggler,
        private readonly CompanySelector $companySelector,
        private readonly IncomeAndExpensesSetup $incomeAndExpenses,
        private readonly ?TrialManagerInterface $trialManager = null,
        private readonly ?DefaultPlanProvider $defaultPlanProvider = null,
        private readonly ?FreePlanAllowance $freePlanAllowance = null,
        private readonly ?PlanRepositoryInterface $planRepository = null,
        private readonly ?TrialInvitations $trialInvitations = null,
        private readonly ?CoveredSubscriptionProvider $coverage = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $user = $this->security->getUser();
        assert($user instanceof User);

        // A second company that could neither be free nor paid for would only
        // be left pending in the company list: it is not created at all.
        // A trial invitation followed brings its own plan: never blocked.
        $invitation = $this->toggler->isActive('saas_enabled') ? $this->trialInvitations?->claimedBy($user) : null;
        $creationBlocked = $this->toggler->isActive('saas_enabled') && ! $invitation instanceof TrialInvitation && $this->hasNoPlanToOffer($user);

        $form = $this->createForm(CompanyType::class);
        $form->handleRequest($request);

        if (! $creationBlocked && $form->isSubmitted() && $form->isValid()) {
            $company = $form->getData();
            assert($company instanceof Company);

            $company->addUser($user, CompanyRole::Owner);

            $this->companyRepository->save($company);

            $request->getSession()->set('company', $company->getId());
            $this->companySelector->switchCompany($company->getId());

            if ($form->has('workflow') && $form->get('workflow')->getData() === CompanyWorkflow::IncomeAndExpenses->value) {
                $this->incomeAndExpenses->apply();
            }

            return new RedirectResponse($this->router->generate('_dashboard'));
        }

        $planPrice = null;
        $userHasTrial = false;
        $planHasTrial = false;
        $trialDuration = null;
        $planIsFree = false;
        $freePlanTaken = false;
        $coveredBy = null;
        $agencyWithoutRoom = null;

        if ($this->toggler->isActive('saas_enabled')) {
            // An agency's next company comes under its subscription: "Payment
            // required", it read (22/12/2026).
            $coveredBy = $this->coverage?->hostWithRoomFor($user);
            $agencyWithoutRoom = $coveredBy instanceof Company ? null : $this->coverage?->agencyWithoutRoom($user);
            $userHasTrial = $this->trialManager?->userHasTrial($user) ?? false;
            $planIsFree = $this->defaultPlanProvider?->get()?->isFree() ?? false;
            // One free company per account: a second one will have to pick a
            // paid plan once created.
            $freePlanTaken = $planIsFree && ($this->freePlanAllowance?->ownsFreeCompany($user) ?? false);

            // Only surface the default plan's price/trial when this is the
            // user's first company — additional companies route through the
            // plan picker after creation, so the price isn't known yet.
            if (! $userHasTrial) {
                $plan = $this->defaultPlanProvider?->get();
                if ($plan instanceof Plan) {
                    $formatter = new IntlMoneyFormatter(
                        new NumberFormatter($request->getLocale(), NumberFormatter::CURRENCY),
                        new ISOCurrencies()
                    );
                    // The plans are sold in euros, see PlanPeriodExtension.
                    $planPrice = $formatter->format(Money::EUR($plan->getPrice()));

                    $trialDuration = $plan->getTrialDuration();
                    $planHasTrial = $trialDuration instanceof DateInterval;
                }
            }
        }

        return $this->render(
            '@AugiasCore/Company/create.html.twig',
            [
                'form' => $form,
                'allowCancel' => ! $user->getCompanies()->isEmpty(),
                'planPrice' => $planPrice,
                'userHasTrial' => $userHasTrial,
                'planHasTrial' => $planHasTrial,
                'trialDuration' => $trialDuration,
                'planIsFree' => $planIsFree,
                'freePlanTaken' => $freePlanTaken,
                'creationBlocked' => $creationBlocked,
                'invitation' => $invitation,
                'coveredBy' => $coveredBy,
                'agencyWithoutRoom' => $agencyWithoutRoom,
            ]
        );
    }

    private function hasNoPlanToOffer(User $user): bool
    {
        if (! ($this->defaultPlanProvider?->get()?->isFree() ?? false) || ! ($this->freePlanAllowance?->ownsFreeCompany($user) ?? false)) {
            return false;
        }

        foreach ($this->planRepository?->findAllOrdered() ?? [] as $plan) {
            if (! $plan->isFree()) {
                return false;
            }
        }

        return true;
    }
}
