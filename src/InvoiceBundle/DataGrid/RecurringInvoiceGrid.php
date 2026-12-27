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

namespace Augias\InvoiceBundle\DataGrid;

use Augias\CoreBundle\Doctrine\NotArchived;
use Augias\DataGridBundle\Attributes\AsDataGrid;
use Augias\DataGridBundle\GridBuilder\Query;
use Augias\InvoiceBundle\Enum\RecurringInvoiceStatus;
use Doctrine\ORM\EntityManagerInterface;
use Override;

#[AsDataGrid(name: self::GRID_NAME, title: 'Recurring Invoices')]
class RecurringInvoiceGrid extends BaseRecurringInvoiceGrid
{
    final public const string GRID_NAME = 'recurring_invoice_grid';

    #[Override]
    public function query(EntityManagerInterface $entityManager, Query $query): Query
    {
        $queryBuilder = $query->getQueryBuilder();
        NotArchived::in($queryBuilder, $query->getRootAlias());
        $queryBuilder->andWhere(sprintf('%s.status != :completedStatus', $query->getRootAlias()))
            ->setParameter('completedStatus', RecurringInvoiceStatus::Complete->value);

        return parent::query($entityManager, $query);
    }
}
