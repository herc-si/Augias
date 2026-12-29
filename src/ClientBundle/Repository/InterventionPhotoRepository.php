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

namespace Augias\ClientBundle\Repository;

use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\InvoiceBundle\Entity\Invoice;
use Doctrine\Persistence\ManagerRegistry;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * @extends EntityRepository<InterventionPhoto>
 */
class InterventionPhotoRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InterventionPhoto::class);
    }

    /**
     * What the client sees of the work behind their invoice.
     *
     * @return list<InterventionPhoto>
     */
    public function shownOn(Invoice $invoice): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.intervention', 'i')
            ->where('i.invoice = :invoice')
            ->andWhere('p.clientVisible = true')
            ->setParameter('invoice', $invoice->getId(), UlidType::NAME)
            ->orderBy('i.date', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
