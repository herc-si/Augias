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

namespace Augias\ElectronicInvoicingBundle\Tests\Reform;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\ElectronicInvoicingBundle\Reform\EReportingObligation;
use Augias\ElectronicInvoicingBundle\Reform\ReformCalendar;
use Augias\ElectronicInvoicingBundle\Repository\ReformDateRepository;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\TaxBundle\Entity\TaxIdentifier;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Augias\TaxBundle\Repository\TaxIdentifierRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(EReportingObligation::class)]
final class EReportingObligationTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testACompanyWithoutSirenOwesNoReporting(): void
    {
        $obligation = $this->obligation('2030-01-01');

        self::assertNull($obligation->requiredOn());
        self::assertFalse($obligation->isRequired());
    }

    public function testASmallCompanyReportsFromSeptember2027(): void
    {
        $this->french();

        self::assertSame('2027-09-01', $this->obligation('2027-08-31')->requiredOn()?->format('Y-m-d'));
        self::assertFalse($this->obligation('2027-08-31')->isRequired());
        self::assertTrue($this->obligation('2027-09-01')->isRequired());
    }

    /**
     * The register's size of the company, kept from the setup: a mid-sized or
     * large one reports with the large companies, a year before.
     */
    public function testAMidSizedOrLargeCompanyReportsAYearBefore(): void
    {
        $this->french();
        $this->company->setSizeCategory('ETI');
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();

        self::assertSame('2026-09-01', $this->obligation('2026-12-09')->requiredOn()?->format('Y-m-d'));
        self::assertTrue($this->obligation('2026-12-09')->isRequired());
    }

    private function obligation(string $now): EReportingObligation
    {
        $container = self::getContainer();
        $clock = new MockClock($now);
        $entityManager = $container->get('doctrine.orm.entity_manager');

        return new EReportingObligation(
            new ReformCalendar($container->get(ReformDateRepository::class), $entityManager, $clock),
            $container->get(TaxIdentifierRepository::class),
            $container->get(CompanySelector::class),
            $entityManager,
            $clock,
        );
    }

    private function french(): void
    {
        $siren = new TaxIdentifier()->setLabel(TaxIdentifierType::SIREN)->setValue('732829320');
        $siren->setCompany($this->company);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist($siren);
        $entityManager->flush();
    }
}
