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

namespace Augias\BillBundle\Repository;

use Augias\BillBundle\Entity\BillPayment;
use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\ClientBundle\Entity\Client;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends EntityRepository<BillPayment>
 */
class BillPaymentRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillPayment::class);
    }

    /**
     * How this supplier was last paid: most are paid the same way each time.
     */
    public function lastMethodFor(Client $supplier): ?BillPaymentMethod
    {
        $payment = $this->createQueryBuilder('p')
            ->join('p.bill', 'b')
            ->andWhere('b.supplier = :supplier')
            // Typed: an entity bound bare reaches PostgreSQL as a string, not as the ULID's bytes.
            ->setParameter('supplier', $supplier->getId(), UlidType::NAME)
            ->orderBy('p.paidDate', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $payment instanceof BillPayment ? $payment->getMethod() : null;
    }
}
