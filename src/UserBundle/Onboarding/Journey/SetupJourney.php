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

namespace Augias\UserBundle\Onboarding\Journey;

use const JSON_THROW_ON_ERROR;
use Augias\CoreBundle\Company\CompanyBankDetails;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Onboarding\ElectronicInvoicingOnboarding;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserSetting;
use Augias\UserBundle\Enum\UserSettingType;
use Augias\UserBundle\Repository\UserSettingRepository;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;
use function array_filter;
use function array_search;
use function array_values;
use function in_array;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;

/**
 * The setup journey a new account goes through, from creating its company to
 * its second factor, so that nothing is left half done (Rémi, 23/11/2026):
 * signing up used to ask only for a name, leave the second factor to the
 * first page after, and never ask for the SIREN, the address or the VAT
 * regime outside the electronic invoicing setup.
 *
 * Each step says whether it is done from the data itself — a SIREN saved
 * from the settings counts as much as one typed here — and the journey
 * resumes at the first step neither done nor left for later. A step that
 * cannot be left (the company, who it is) has to be done before the next one
 * is reached. The second factor was one of those on the service until
 * 07/12/2026; left for later, it waits in the dashboard's checklist.
 *
 * @see \Augias\UserBundle\Tests\Functional\SetupJourneyTest
 */
final readonly class SetupJourney
{
    private const array NOT_CLIENTS_ONLY = [SetupStep::ElectronicInvoicing, SetupStep::Documents];

    public function __construct(
        private UserSettingRepository $settings,
        private EntityManagerInterface $entityManager,
        private CompanySelector $companySelector,
        private ElectronicInvoicingOnboarding $einvoicing,
        private CompanyBankDetails $bankDetails,
    ) {
    }

    /**
     * @return list<JourneyStep>
     */
    public function steps(User $user): array
    {
        $skipped = $this->skipped($user);
        $hasCompany = $this->companySelector->getCompany() instanceof Ulid && ! $user->getCompanies()->isEmpty();
        $progress = $hasCompany ? $this->einvoicing->progress() : null;

        // A company only there to pay for its owner's clients sends nothing in
        // its own name: who it is, for our invoices, is all it needs.
        $clientsOnly = $hasCompany && $this->isClientsOnly();

        $steps = [];
        foreach (SetupStep::cases() as $step) {
            if ($clientsOnly && in_array($step, self::NOT_CLIENTS_ONLY, true)) {
                continue;
            }

            $done = match ($step) {
                SetupStep::Company => $hasCompany,
                SetupStep::Identity => $progress->identityDone ?? false,
                SetupStep::ElectronicInvoicing => $progress->connected ?? false,
                SetupStep::Documents => $hasCompany && $this->bankDetails->get() !== null,
                SetupStep::Security => $user->isTotpAuthenticationEnabled(),
            };

            $skippable = match ($step) {
                SetupStep::Company, SetupStep::Identity => false,
                default => true,
            };

            $steps[] = new JourneyStep($step, $done, $skippable && in_array($step->value, $skipped, true), $skippable);
        }

        return $steps;
    }

    /**
     * Where the journey stands: the first step nothing has settled yet; null
     * once each is done or left for later.
     */
    public function current(User $user): ?JourneyStep
    {
        foreach ($this->steps($user) as $step) {
            if (! $step->isSettled()) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Whether $step may be shown: one already settled, to go back to, or the
     * current one. A later one would jump past a step that cannot be left.
     */
    public function canShow(User $user, SetupStep $step): bool
    {
        foreach ($this->steps($user) as $journeyStep) {
            if ($journeyStep->step === $step) {
                return true;
            }

            if (! $journeyStep->isSettled()) {
                return false;
            }
        }

        return false;
    }

    /**
     * The step after $step, or null when it was the last.
     */
    public function after(SetupStep $step): ?SetupStep
    {
        $cases = SetupStep::cases();
        $index = array_search($step, $cases, true);

        return $cases[$index + 1] ?? null;
    }

    public function skip(User $user, SetupStep $step): void
    {
        $skipped = $this->skipped($user);
        if (! in_array($step->value, $skipped, true)) {
            $skipped[] = $step->value;
        }

        $this->settings->saveSetting($user, UserSettingType::OnboardingSkipped, json_encode($skipped, JSON_THROW_ON_ERROR));
        $this->entityManager->flush();
    }

    /**
     * What to say at the end of the journey, as a flash type and message:
     * "all set" only when it is, and the platform named when it is what is
     * missing, since nothing else on the way out says invoices do not flow.
     *
     * @return array{string, string}
     */
    public function finishedMessage(User $user): array
    {
        // Without the dashboard, whose list keeps what was left for later.
        if ($this->isClientsOnly()) {
            return ['success', 'onboarding.flash.clients_only'];
        }

        $later = false;

        foreach ($this->steps($user) as $journeyStep) {
            if ($journeyStep->step === SetupStep::ElectronicInvoicing && ! $journeyStep->done) {
                return ['warning', 'onboarding.flash.einvoicing_not_connected'];
            }

            $later = $later || ($journeyStep->skipped && ! $journeyStep->done);
        }

        return $later ? ['success', 'onboarding.flash.journey_done_later'] : ['success', 'onboarding.flash.onboarding_complete'];
    }

    private function isClientsOnly(): bool
    {
        $company = $this->companySelector->getCompany();

        return $company instanceof Ulid && $this->entityManager->find(Company::class, $company)?->isClientsOnly() === true;
    }

    public function start(User $user): void
    {
        if ($this->isStarted($user)) {
            return;
        }

        $this->settings->saveSetting($user, UserSettingType::OnboardingStartedAt, CarbonImmutable::now()->format('Y-m-d H:i:s'));
        $this->entityManager->flush();
    }

    public function isStarted(User $user): bool
    {
        return $this->setting($user, UserSettingType::OnboardingStartedAt) !== null;
    }

    public function isFinished(User $user): bool
    {
        return in_array($this->setting($user, UserSettingType::OnboardComplete), ['true', 'dismissed'], true);
    }

    /**
     * Under way: begun, and not finished yet.
     */
    public function isUnderWay(User $user): bool
    {
        return $this->isStarted($user) && ! $this->isFinished($user);
    }

    public function finish(User $user): void
    {
        $this->settings->saveSetting($user, UserSettingType::OnboardComplete, 'true');
        $this->settings->saveSetting($user, UserSettingType::OnboardingCompletedAt, CarbonImmutable::now()->format('Y-m-d H:i:s'));
        $this->entityManager->flush();
    }

    /**
     * @return list<string>
     */
    private function skipped(User $user): array
    {
        $value = $this->setting($user, UserSettingType::OnboardingSkipped);
        $skipped = $value !== null ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : [];

        return is_array($skipped) ? array_values(array_filter($skipped, is_string(...))) : [];
    }

    private function setting(User $user, UserSettingType $type): ?string
    {
        $setting = $this->settings->findOneBy(['user' => $user, 'key' => $type]);

        return $setting instanceof UserSetting ? $setting->getValue() : null;
    }
}
