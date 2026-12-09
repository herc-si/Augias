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

namespace Augias\BillBundle\Tax;

use const SORT_NUMERIC;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\BillBundle\Repository\BillRepository;
use Augias\CoreBundle\Entity\Company;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Bridge\Doctrine\Types\UlidType;
use function array_map;
use function array_values;
use function ksort;

/**
 * The VAT a company in franchise en base owes on the services it bought
 * from businesses abroad: due, and not deductible, since it charges none
 * (CGI art. 283-2 and 293 B). It is declared on a 3310-CA3 for the month
 * it became due.
 *
 * Read from the purchases themselves: such a company keeps no purchase
 * journal in Augias. Dated on the supplier's invoice, as for a company
 * that charges VAT.
 *
 * @see \Augias\BillBundle\Tests\Tax\FranchiseReverseChargeTest
 */
final readonly class FranchiseReverseCharge
{
    /** @var list<BillStatus> a purchase received and standing */
    private const array RECEIVED = [BillStatus::Pending, BillStatus::Overdue, BillStatus::Paid];

    public function __construct(
        private BillRepository $bills,
        private ReverseCharge $reverseCharge,
    ) {
    }

    /**
     * By rate, the base and the tax owed, both in minor units; a supplier's
     * credit note takes its share back.
     *
     * @return list<array{rate: string, base: BigInteger, tax: BigInteger}>
     */
    public function owed(Company $company, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<Bill> $bills */
        $bills = $this->bills->createQueryBuilder('b')
            ->andWhere('b.company = :company')
            ->andWhere('b.issueDate >= :from')
            ->andWhere('b.issueDate <= :to')
            ->andWhere('b.status IN (:statuses)')
            ->setParameter('company', $company->getId(), UlidType::NAME)
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('to', $to, Types::DATE_IMMUTABLE)
            ->setParameter('statuses', array_map(static fn (BillStatus $status): string => $status->value, self::RECEIVED))
            ->getQuery()
            ->getResult();

        $owed = [];

        foreach ($bills as $bill) {
            if (! $this->reverseCharge->appliesUnderFranchise($bill)) {
                continue;
            }

            $rate = $this->reverseCharge->rate($bill);
            $base = $bill->getNetAmount()->toBigInteger();
            $tax = $this->reverseCharge->tax($bill);

            if ($bill->isCreditNote()) {
                $base = $base->negated();
                $tax = $tax->negated();
            }

            $owed[$rate] ??= ['rate' => $rate, 'base' => BigInteger::zero(), 'tax' => BigInteger::zero()];
            $owed[$rate]['base'] = $owed[$rate]['base']->plus($base);
            $owed[$rate]['tax'] = $owed[$rate]['tax']->plus($tax);
        }

        ksort($owed, SORT_NUMERIC);

        return array_values($owed);
    }
}
