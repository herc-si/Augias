<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\ElectronicInvoicingBundle\Reform;

use Augias\CoreBundle\Company\CompanySelectorInterface;
use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Enum\ReformMilestone;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Service\ResetInterface;
use function in_array;
use function trim;

/**
 * When e-reporting becomes compulsory for the selected company: a mid-sized or
 * large one (ETI, GE in the State's register) reports from the date large
 * companies issue electronic invoices, a small one a year later. A company
 * without a SIREN is not French and owes nothing: no date.
 *
 * Until that date the switches can be turned off; from it they stay on.
 */
final class EReportingObligation implements ResetInterface
{
    /** Categories of the register that report with the large companies. */
    private const array LARGE = ['ETI', 'GE'];

    /** @var array<string, DateTimeImmutable|false> false: no obligation */
    private array $dates = [];

    public function __construct(
        private readonly ReformCalendar $calendar,
        private readonly TaxIdentifierRepository $taxIdentifiers,
        private readonly CompanySelectorInterface $companySelector,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Null when the selected company owes no e-reporting. */
    public function requiredOn(): ?DateTimeImmutable
    {
        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            return null;
        }

        $this->dates[$companyId->toString()] ??= $this->dateFor($companyId);
        $date = $this->dates[$companyId->toString()];

        return $date === false ? null : $date;
    }

    /** Reached: the switches stay on. */
    public function isRequired(): bool
    {
        $date = $this->requiredOn();

        return $date instanceof DateTimeImmutable && $this->clock->now()->format('Y-m-d') >= $date->format('Y-m-d');
    }

    /** The date small companies follow, for a text that names no company. */
    public function smallCompaniesOn(): DateTimeImmutable
    {
        return $this->calendar->date(ReformMilestone::ReportSmall);
    }

    public function reset(): void
    {
        $this->dates = [];
    }

    private function dateFor(Ulid $companyId): DateTimeImmutable | false
    {
        if (! $this->isFrench($companyId)) {
            return false;
        }

        $company = $this->entityManager->find(Company::class, $companyId);
        $large = $company instanceof Company && in_array($company->getSizeCategory(), self::LARGE, true);

        return $this->calendar->date($large ? ReformMilestone::IssueLarge : ReformMilestone::ReportSmall);
    }

    private function isFrench(Ulid $companyId): bool
    {
        foreach ($this->taxIdentifiers->findCompanyIdentifiers($companyId) as $identifier) {
            if (in_array($identifier->getLabel(), [TaxIdentifierType::SIREN, TaxIdentifierType::SIRET], true) && '' !== trim((string) $identifier->getValue())) {
                return true;
            }
        }

        return false;
    }
}
