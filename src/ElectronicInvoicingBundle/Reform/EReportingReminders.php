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

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Company\CompanySelectorInterface;
use Augias\ElectronicInvoicingBundle\Enum\ReformMilestone;
use Augias\ElectronicInvoicingBundle\Enum\ReportedSales;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicReportManager;
use Augias\ElectronicInvoicingBundle\Manager\ForeignSaleBuilder;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicInvoiceProviderRegistry;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function array_any;
use function in_array;
use function trim;

/**
 * Tells a company that its sales to private individuals, or to businesses
 * abroad, are not reported:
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
        private SalesReporting $reporting,
        private ElectronicInvoiceProviderRegistry $providers,
        private TaxIdentifierRepository $taxIdentifiers,
        private CompanySelectorInterface $companySelector,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private ForeignSaleBuilder $foreignSales,
    ) {
    }

    /**
     * For the selected company, empty when there is nothing to say.
     *
     * @return list<EReportingReminder>
     */
    public function current(): array
    {
        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            return [];
        }

        // Asked on every page: the cheapest reasons to stay silent first.
        $requiredOn = $this->calendar->date(ReformMilestone::ReportSmall);

        if ($this->clock->now()->format('Y-m-d') < $requiredOn->modify(self::AHEAD)->format('Y-m-d')) {
            return [];
        }

        $hasPlatform = $this->providers->hasActiveProvider();
        $reminders = [];

        foreach (ReportedSales::cases() as $sales) {
            if (! $this->reporting->concerns($sales)) {
                continue;
            }

            $switchedOn = $this->reporting->switchedOnSince($sales) instanceof DateTimeImmutable;

            if ($switchedOn && $hasPlatform) {
                continue;
            }

            if (! $this->isFrench($companyId)) {
                return [];
            }

            $sold = match ($sales) {
                ReportedSales::PrivateIndividuals => $this->sellsToPrivateIndividuals($companyId),
                ReportedSales::BusinessesAbroad => $this->sellsToBusinessesAbroad($companyId),
                ReportedSales::PurchasesAbroad => $this->buysFromBusinessesAbroad($companyId),
            };

            if ($sold) {
                $reminders[] = new EReportingReminder($sales, $requiredOn, $this->calendar->isReached(ReformMilestone::ReportSmall), $switchedOn);
            }
        }

        return $reminders;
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

    private function sellsToBusinessesAbroad(Ulid $companyId): bool
    {
        /** @var list<Client> $clients */
        $clients = $this->entityManager->getRepository(Client::class)->createQueryBuilder('c')
            ->innerJoin('c.addresses', 'a')
            ->andWhere('c.company = :company')
            ->andWhere('c.isCompany = :business')
            ->andWhere('a.country NOT IN (:france)')
            ->andWhere('EXISTS (SELECT i.id FROM ' . Invoice::class . ' i WHERE i.client = c AND i.status IN (:issued))')
            ->setParameter('company', $companyId, UlidType::NAME)
            ->setParameter('business', true)
            ->setParameter('france', ['', ...ForeignSaleBuilder::FRENCH_VAT_TERRITORY])
            ->setParameter('issued', ElectronicReportManager::ISSUED)
            ->getQuery()
            ->getResult();

        return array_any($clients, $this->foreignSales->isBusinessAbroad(...));
    }

    /** A supplier abroad on a purchase entered by hand: the platform declares the others. */
    private function buysFromBusinessesAbroad(Ulid $companyId): bool
    {
        /** @var list<Client> $suppliers */
        $suppliers = $this->entityManager->getRepository(Client::class)->createQueryBuilder('c')
            ->innerJoin('c.addresses', 'a')
            ->andWhere('c.company = :company')
            ->andWhere('c.isCompany = :business')
            ->andWhere('a.country NOT IN (:france)')
            ->andWhere('EXISTS (SELECT b.id FROM ' . Bill::class . ' b WHERE b.supplier = c AND b.status NOT IN (:unsettled) AND b.electronicInvoiceReceipt IS NULL)')
            ->setParameter('company', $companyId, UlidType::NAME)
            ->setParameter('business', true)
            ->setParameter('france', ['', ...ForeignSaleBuilder::FRENCH_VAT_TERRITORY])
            ->setParameter('unsettled', [BillStatus::Draft, BillStatus::Cancelled])
            ->getQuery()
            ->getResult();

        return array_any($suppliers, $this->foreignSales->isBusinessAbroad(...));
    }
}
