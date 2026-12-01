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

namespace Augias\BillBundle\Tests\DataGrid;

use Augias\BillBundle\DataGrid\BillGrid;
use Augias\BillBundle\Entity\Bill;
use Augias\ClientBundle\Entity\Client;
use Augias\DataGridBundle\GridBuilder\Query;
use Augias\DataGridBundle\Source\ORMSource;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[CoversClass(BillGrid::class)]
final class BillGridTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    /**
     * The purchase list opens on the latest arrival, whatever the date the
     * supplier put on its invoice (asked for on 01/12/2026).
     */
    public function testPurchasesAreListedFromTheLatestReceivedToTheOldest(): void
    {
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $supplier = new Client();
        $supplier->setCompany($this->company)->setName('Acme Supplies')->setIsClient(false)->setIsSupplier(true);
        $entityManager->persist($supplier);

        foreach ([['OLD', '2026-01-10', '2026-03-01'], ['NEW', '2025-12-01', '2026-11-20'], ['MID', '2026-06-01', '2026-06-02']] as [$number, $issued, $received]) {
            $bill = new Bill();
            $bill->setCompany($this->company)
                ->setSupplier($supplier)
                ->setBillNumber($number)
                ->setIssueDate(new DateTimeImmutable($issued))
                ->setReceivedDate(new DateTimeImmutable($received))
                ->setTotalAmount(BigInteger::of(1000))
                ->setCurrencyCode('EUR');
            $entityManager->persist($bill);
        }
        $entityManager->flush();

        $builder = $entityManager->createQueryBuilder()->select(ORMSource::ALIAS)->from(Bill::class, ORMSource::ALIAS);
        $query = new BillGrid()->query($entityManager, new Query($builder, ORMSource::ALIAS));

        $numbers = array_map(static fn (Bill $bill): ?string => $bill->getBillNumber(), $query->getQueryBuilder()->getQuery()->getResult());

        self::assertSame(['NEW', 'MID', 'OLD'], $numbers);
    }

    public function testANewPurchaseIsReceivedToday(): void
    {
        self::assertEquals(new DateTimeImmutable('today'), new Bill()->getReceivedDate());
    }
}
