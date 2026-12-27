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

namespace Augias\SaasBundle\Subscription;

use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Onboarding\ElectronicInvoicingOnboarding;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Whether the open company is managed in Augias, or only there to pay for the
 * companies its owner looks after (Rémi, 27/12/2026).
 *
 * @see \Augias\SaasBundle\Tests\Functional\ClientsOnlyCompanyTest
 */
final readonly class ClientsOnlySwitch
{
    public function __construct(
        private CoveredSubscriptionProvider $coverage,
        private NeverUsedCompany $neverUsed,
        private ElectronicInvoicingOnboarding $einvoicing,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Nothing recorded in it, nothing received for it: its pages are about to
     * close. One another subscription pays for has nobody to pay for.
     */
    public function canStopManaging(Company $company): bool
    {
        return ! $company->isClientsOnly()
            && ! $company->isClosing()
            && ! $this->coverage->hasCover($company)
            && $this->neverUsed->isSatisfiedBy($company)
            && ! $this->einvoicing->progress()->connected;
    }

    /**
     * Managed, it takes a place in its plan, which may have none left.
     */
    public function canStartManaging(Company $company): bool
    {
        return $company->isClientsOnly() && ! $company->isClosing() && $this->coverage->hasRoomForItself($company);
    }

    public function switch(Company $company): bool
    {
        if (! $this->canStopManaging($company) && ! $this->canStartManaging($company)) {
            return false;
        }

        $company->setClientsOnly(! $company->isClientsOnly());
        $this->entityManager->flush();

        return true;
    }
}
