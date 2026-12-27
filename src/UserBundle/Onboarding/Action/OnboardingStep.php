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

namespace Augias\UserBundle\Onboarding\Action;

use Augias\CoreBundle\Company\CompanyBankDetails;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Form\Type\BicType;
use Augias\CoreBundle\Form\Type\IbanType;
use Augias\CoreBundle\Form\Type\ImageUploadType;
use Augias\ElectronicInvoicingBundle\Form\Type\CompanyIdentityType;
use Augias\ElectronicInvoicingBundle\Onboarding\CompanyIdentity;
use Augias\ElectronicInvoicingBundle\Onboarding\ElectronicInvoicingOnboarding;
use Augias\ElectronicInvoicingBundle\Onboarding\PlatformConnectionGate;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Onboarding\Journey\JourneyStep;
use Augias\UserBundle\Onboarding\Journey\SetupJourney;
use Augias\UserBundle\Onboarding\Journey\SetupStep;
use Augias\UserBundle\Onboarding\RefusedFields;
use Augias\UserBundle\Twig\Components\TwoFactorSettings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Ulid;
use function array_map;
use function array_search;
use function assert;
use function count;
use function is_string;
use function trim;

/**
 * One step of the setup journey, once the company exists: who it is, its
 * documents, then the second factor (SetupJourney). Each step saved leads to
 * the next one left. Electronic invoicing and a first invoice are no longer
 * part of it (Rémi, 30/11/2026): they made signing up long, and are set up
 * from their own pages, which the dashboard points to.
 *
 * @see \Augias\UserBundle\Tests\Functional\SetupJourneyTest
 */
#[IsGranted('IS_AUTHENTICATED')]
final class OnboardingStep extends AbstractController
{
    public function __construct(
        private readonly SetupJourney $journey,
        private readonly ElectronicInvoicingOnboarding $einvoicing,
        private readonly SystemConfig $systemConfig,
        private readonly RefusedFields $refusedFields,
        private readonly PlatformConnectionGate $connectionGate,
        private readonly CompanySelector $companySelector,
    ) {
    }

    public function __invoke(Request $request, string $step): Response
    {
        $user = $this->getUser();
        assert($user instanceof User);

        $step = SetupStep::tryFrom($step);

        if (! $step instanceof SetupStep || $step === SetupStep::Company || ! $this->journey->canShow($user, $step)) {
            return $this->redirectToRoute('_onboarding');
        }

        $current = $this->stepOf($user, $step);

        if ($request->isMethod('POST') && $request->request->has('skip')) {
            if ($this->isCsrfTokenValid('onboarding_skip', (string) $request->request->get('_token')) && $current->skippable) {
                $this->journey->skip($user, $step);
            }

            return $this->carryOn($user);
        }

        $view = match ($step) {
            SetupStep::Identity => $this->identity($request, $user),
            SetupStep::ElectronicInvoicing => $this->electronicInvoicing($request, $user),
            SetupStep::Documents => $this->documents($request, $user),
            SetupStep::Security => $this->security($request, $user),
        };

        if ($view instanceof Response) {
            return $view;
        }

        $steps = $this->journey->steps($user);

        return $this->render('@AugiasUser/Onboarding/onboarding.html.twig', $view + [
            'currentStep' => $step->value,
            'step' => $current,
            'steps' => $steps,
            'position' => (int) array_search($step, array_map(static fn (JourneyStep $journeyStep): SetupStep => $journeyStep->step, $steps), true) + 1,
            'count' => count($steps),
        ]);
    }

    /**
     * @return array<string, mixed>|Response
     */
    private function identity(Request $request, User $user): array | Response
    {
        $clientsOnly = $this->isClientsOnly($user);
        $identity = $this->einvoicing->identity();

        // Its books are kept elsewhere: the revenue book is not offered.
        if ($clientsOnly) {
            $identity->revenueBook = null;
        }

        $form = $this->identityForm($identity);
        $form->handleRequest($request);
        $lookedUp = null;

        if ($form->isSubmitted()) {
            $lookUp = $form->get(CompanyIdentityType::LOOK_UP);
            assert($lookUp instanceof ClickableInterface);
            $typed = $form->getData();
            assert($typed instanceof CompanyIdentity);

            if ($lookUp->isClicked()) {
                $filled = $this->einvoicing->lookUp($typed);
                if ($clientsOnly) {
                    $filled->revenueBook = null;
                }
                // Found even when the name is not public (« diffusion partielle »).
                $lookedUp = $filled->siren !== null && $this->einvoicing->registryHas($filled->siren);
                // A new form over the filled data, without the errors of
                // what was not typed yet.
                $form = $this->identityForm($filled);
            } elseif ($form->isValid()) {
                $this->einvoicing->saveIdentity($typed);

                return $this->carryOn($user);
            } else {
                $this->refusedFields->log($user, SetupStep::Identity, $form);
            }
        }

        return ['form' => $form->createView(), 'lookedUp' => $lookedUp, 'clientsOnly' => $clientsOnly];
    }

    private function isClientsOnly(User $user): bool
    {
        $company = $this->companySelector->getCompany();

        return $company instanceof Ulid && $user->getCompanies()->exists(
            static fn (int $key, Company $candidate): bool => $candidate->isClientsOnly() && $candidate->getId()->equals($company),
        );
    }

    /**
     * Connected on the platform's own pages, which come back here
     * (Setup\Connect::RETURN_TO_ONBOARDING). Posted to only to go on once
     * connected; "later" is the shared skip.
     *
     * @return array<string, mixed>|Response
     */
    private function electronicInvoicing(Request $request, User $user): array | Response
    {
        if ($request->isMethod('POST') && $this->stepOf($user, SetupStep::ElectronicInvoicing)->done) {
            return $this->carryOn($user);
        }

        return [
            'progress' => $this->einvoicing->progress(),
            'waitsForCardUntil' => $this->connectionGate->waitsForCardUntil(),
        ];
    }

    /**
     * @return FormInterface<CompanyIdentity>
     */
    private function identityForm(CompanyIdentity $identity): FormInterface
    {
        return $this->createForm(CompanyIdentityType::class, $identity, [
            'action' => $this->generateUrl('_onboarding_step', ['step' => SetupStep::Identity->value]),
        ]);
    }

    /**
     * Each field is saved on its own: an IBAN mistyped does not lose the logo
     * sent with it, which the browser would not send again.
     *
     * @return array<string, mixed>|Response
     */
    private function documents(Request $request, User $user): array | Response
    {
        $form = $this->createFormBuilder([
            'bankName' => $this->systemConfig->get(CompanyBankDetails::BANK_NAME),
            'iban' => $this->systemConfig->get(CompanyBankDetails::IBAN),
            'bic' => $this->systemConfig->get(CompanyBankDetails::BIC),
        ])
            ->add('logo', ImageUploadType::class, ['required' => false, 'label' => 'onboarding.documents.fields.logo'])
            ->add('bankName', TextType::class, ['required' => false, 'label' => 'onboarding.documents.fields.bank_name', 'attr' => ['maxlength' => 100]])
            ->add('iban', IbanType::class, ['required' => false, 'label' => 'onboarding.documents.fields.iban'])
            ->add('bic', BicType::class, ['required' => false, 'label' => 'onboarding.documents.fields.bic'])
            ->add('save', SubmitType::class, ['label' => 'onboarding.navigation.continue'])
            ->getForm()
            ->handleRequest($request);

        if ($form->isSubmitted()) {
            // An error of the form itself (an expired token) vouches for nothing.
            if (count($form->getErrors()) === 0) {
                $this->saveDocuments($form);
            }

            if ($form->isValid()) {
                // Saved without an IBAN: the person chose to go on without one.
                if (! $this->stepOf($user, SetupStep::Documents)->done) {
                    $this->journey->skip($user, SetupStep::Documents);
                }

                return $this->carryOn($user);
            }

            $this->refusedFields->log($user, SetupStep::Documents, $form);
        }

        return ['form' => $form->createView(), 'logoSaved' => (string) $this->systemConfig->get('system/company/logo') !== ''];
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function saveDocuments(FormInterface $form): void
    {
        $logo = $form->get('logo');
        if ($logo->isValid() && is_string($logo->getData()) && $logo->getData() !== '') {
            $this->systemConfig->set('system/company/logo', $logo->getData());
        }

        foreach (['bankName' => CompanyBankDetails::BANK_NAME, 'iban' => CompanyBankDetails::IBAN, 'bic' => CompanyBankDetails::BIC] as $name => $setting) {
            $field = $form->get($name);
            if ($field->isValid()) {
                $this->systemConfig->set($setting, trim((string) $field->getData()));
            }
        }
    }

    /**
     * Set up on the second factor's own page: it offers to come back here
     * once the app is there (TwoFactorSettings::resume).
     *
     * @return array<string, mixed>|Response
     */
    private function security(Request $request, User $user): array | Response
    {
        if ($request->isMethod('POST')) {
            if ($this->stepOf($user, SetupStep::Security)->done) {
                return $this->carryOn($user);
            }

            $request->getSession()->set(TwoFactorSettings::RESUME_SESSION_KEY, $this->generateUrl('_onboarding'));

            return $this->redirectToRoute('_2fa_list');
        }

        return [];
    }

    /**
     * On to the first step left, or out of the journey once none is.
     */
    private function carryOn(User $user): Response
    {
        $next = $this->journey->current($user);

        if (! $next instanceof JourneyStep) {
            $this->journey->finish($user);
            [$type, $message] = $this->journey->finishedMessage($user);
            $this->addFlash($type, $message);

            return $this->redirectToRoute('_dashboard');
        }

        return $this->redirectToRoute('_onboarding_step', ['step' => $next->step->value]);
    }

    private function stepOf(User $user, SetupStep $step): JourneyStep
    {
        foreach ($this->journey->steps($user) as $journeyStep) {
            if ($journeyStep->step === $step) {
                return $journeyStep;
            }
        }

        throw new \LogicException('Every step is part of the journey.');
    }
}
