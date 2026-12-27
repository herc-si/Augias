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

namespace Augias\SupplierBundle\DataGrid;

use Augias\BillBundle\Repository\BillRepository;
use Augias\ClientBundle\DataGrid\BaseClientGrid;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Repository\ClientRepository;
use Augias\CoreBundle\Doctrine\NotArchived;
use Augias\DataGridBundle\Attributes\AsDataGrid;
use Augias\DataGridBundle\GridBuilder\Action\EditAction;
use Augias\DataGridBundle\GridBuilder\Action\ViewAction;
use Augias\DataGridBundle\GridBuilder\Batch\BatchAction;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\PhoneSlot;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Augias\DataGridBundle\GridBuilder\Query;
use Augias\DataGridBundle\Source\ORMSource;
use Augias\MoneyBundle\Formatter\MoneyFormatterInterface;
use Doctrine\ORM\EntityManagerInterface;
use Money\Currency;
use Money\Money;
use Override;
use Symfony\Component\Translation\TranslatableMessage;
use function implode;

/**
 * A filtered view of {@see \Augias\ClientBundle\Entity\Client} — every
 * row with {@see \Augias\ClientBundle\Entity\Client::isSupplier()} true
 * — rather than a separate table: a party is a client, a supplier, or both,
 * on the same record.
 *
 * @see \Augias\SupplierBundle\Tests\DataGrid\SupplierGridTest
 */
#[AsDataGrid(name: 'supplier_grid', title: 'Suppliers')]
final class SupplierGrid extends BaseClientGrid
{
    public function __construct(
        private readonly BillRepository $bills,
        private readonly MoneyFormatterInterface $moneyFormatter,
    ) {
    }

    /**
     * The client's two balances are about sales: here they read as nothing
     * owed to a supplier with bills to pay. What is owed takes their place.
     *
     * @return list<Column>
     */
    #[Override]
    public function columns(): array
    {
        $columns = [];

        foreach (parent::columns() as $column) {
            if ('total' === $column->getField()) {
                continue;
            }

            $columns[] = 'outstanding' === $column->getField() ? $this->owedColumn() : $column;
        }

        return $columns;
    }

    private function owedColumn(): Column
    {
        return StringColumn::new('owed')
            ->phone(PhoneSlot::Detail, 'datagrid.phone.owed')
            ->label(new TranslatableMessage('supplier.grid.owed'))
            ->cellClass('col-money')
            ->sortable(false)
            ->searchable(false)
            ->formatValue(function (mixed $value, Client $supplier): string {
                $amounts = [];

                foreach ($this->bills->getOutstandingByCurrency($supplier) as $currency => $amount) {
                    $amounts[] = $this->moneyFormatter->format(new Money((string) $amount, new Currency($currency)));
                }

                return [] === $amounts ? '—' : implode(' + ', $amounts);
            });
    }

    #[Override]
    public function query(EntityManagerInterface $entityManager, Query $query): Query
    {
        $query = parent::query($entityManager, $query);
        NotArchived::in($query->getQueryBuilder(), ORMSource::ALIAS);

        $query->getQueryBuilder()
            ->andWhere(ORMSource::ALIAS . '.isSupplier = true');

        return $query;
    }

    /**
     * @return list<ViewAction|EditAction>
     */
    #[Override]
    public function actions(): array
    {
        return [
            ViewAction::new('_suppliers_view', ['id' => 'id']),
            EditAction::new('_suppliers_edit', ['id' => 'id']),
        ];
    }

    #[Override]
    public function batchActions(): iterable
    {
        // Not a hard delete: a supplier may also be a client (isClient true),
        // so this grid only ever removes the supplier role, never the party
        // itself — mirrors SupplierBundle\Action\Delete's single-record logic.
        yield BatchAction::new('Remove supplier role')
            ->icon('trash')
            ->color('warning')
            ->action(static function (ClientRepository $repository, array $selectedItems): void {
                $repository->removeSupplierRole($selectedItems);
            });
    }

    public function getCreateRoute(): ?string
    {
        return '_suppliers_add';
    }

    #[Override]
    public function getCreateLabel(): ?TranslatableMessage
    {
        return new TranslatableMessage('supplier.grid.create');
    }

    #[Override]
    public function getEmptyTitle(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.supplier.title');
    }

    #[Override]
    public function getEmptyDescription(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.supplier.description');
    }
}
