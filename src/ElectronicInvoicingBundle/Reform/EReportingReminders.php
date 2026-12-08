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
use Augias\ElectronicInvoicingBundle\Enum\ReformMilestone;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicReportManager;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicInvoiceProviderRegistry;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function in_array;
use function trim;

/**
 * Tells a company that its sales to private individuals are not reported:
 * three months before the law requires it, then for as long as they are not.
 * Only a French company that has made such a sale: to the others the date
 * changes nothing.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Reform\EReportingRemindersTest
 */
final readonly class EReportingReminders
{
    private const string AHEAD = '-3 months';

    public function __construct(
        private ReformCalendar $calendar,
        private PrivateSalesReporting $reporting,
        private ElectronicInvoiceProviderRegistry $providers,
        private TaxIdentifierRepository $taxIdentifiers,
        private CompanySelectorInterface $companySelector,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /** For the selected company, null when there is nothing to say. */
    public function current(): ?EReportingReminder
    {
        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            return null;
        }

        // Asked on every page: the cheapest reasons to stay silent first.
        $requiredOn = $this->calendar->date(ReformMilestone::ReportSmall);

        if ($this->clock->now()->format('Y-m-d') < $requiredOn->modify(self::AHEAD)->format('Y-m-d')) {
            return null;
        }

        $switchedOn = $this->reporting->switchedOnSince() instanceof DateTimeImmutable;

        if ($switchedOn && $this->providers->hasActiveProvider()) {
            return null;
        }

        if (! $this->isFrench($companyId) || ! $this->sellsToPrivateIndividuals($companyId)) {
            return null;
        }

        return new EReportingReminder($requiredOn, $this->calendar->isReached(ReformMilestone::ReportSmall), $switchedOn);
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

    private function sellsToPrivateIndividuals(Ulid $companyId): bool
    {
        return [] !== $this->entityManager->getRepository(Invoice::class)->createQueryBuilder('i')
            ->select('i.id')
            ->innerJoin('i.client', 'c')
            ->andWhere('i.company = :company')
            ->andWhere('i.status IN (:issued)')
            ->andWhere('c.isCompany = :business')
            ->setParameter('company', $companyId, UlidType::NAME)
            ->setParameter('issued', ElectronicReportManager::ISSUED)
            ->setParameter('business', false)
            ->setMaxResults(1)
            ->getQuery()
            ->getScalarResult();
    }
}
