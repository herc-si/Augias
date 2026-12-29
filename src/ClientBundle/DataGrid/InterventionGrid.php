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

namespace Augias\ClientBundle\DataGrid;

use Augias\ClientBundle\Entity\Intervention;
use Augias\DataGridBundle\Attributes\AsDataGrid;
use Augias\DataGridBundle\Grid;
use Augias\DataGridBundle\GridBuilder\Action\Action;
use Augias\DataGridBundle\GridBuilder\Action\EditAction;
use Augias\DataGridBundle\GridBuilder\Action\ViewAction;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\PhoneSlot;
use Augias\DataGridBundle\GridBuilder\Column\RelativeDateColumn;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Augias\DataGridBundle\GridBuilder\Filter\DateRangeFilter;
use Augias\DataGridBundle\GridBuilder\Query;
use Augias\DataGridBundle\Source\ORMSource;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Every client's interventions, or with `to_bill` those no invoice was made
 * from.
 */
#[AsDataGrid(name: 'intervention_grid', title: 'Interventions')]
final class InterventionGrid extends Grid
{
    public function entityFQCN(): string
    {
        return Intervention::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        return [
            StringColumn::new('title')
                ->cellClass('col-name')
                ->phone(PhoneSlot::Title)
                ->label('client.intervention.form.title')
                ->linkToRoute('_clients_intervention_view', ['id' => 'id']),
            StringColumn::new('client')
                ->phone(PhoneSlot::Detail)
                ->label('client.intervention.grid.client')
                ->searchIn('client.name')
                ->linkToRoute('_clients_view', ['id' => 'client.id']),
            RelativeDateColumn::new('date')
                ->phone(PhoneSlot::Detail)
                ->label('client.intervention.form.date')
                ->width('long')
                ->filter(new DateRangeFilter('date')),
            StringColumn::new('performedBy')
                ->label('client.intervention.form.performed_by'),
        ];
    }

    /**
     * @return Action[]
     */
    #[Override]
    public function actions(): array
    {
        return [
            ViewAction::new('_clients_intervention_view', ['id' => 'id']),
            EditAction::new('_clients_intervention_edit', ['id' => 'id']),
        ];
    }

    #[Override]
    public function query(EntityManagerInterface $entityManager, Query $query): Query
    {
        $builder = $query->getQueryBuilder()
            ->select(ORMSource::ALIAS, 'client')
            ->innerJoin(ORMSource::ALIAS . '.client', 'client')
            ->orderBy(ORMSource::ALIAS . '.date', 'DESC')
            ->addOrderBy(ORMSource::ALIAS . '.id', 'DESC');

        if ($this->context['to_bill'] ?? false) {
            $builder->andWhere(ORMSource::ALIAS . '.invoice IS NULL');
        }

        return $query;
    }

    public function getCreateRoute(): string
    {
        return '_clients_intervention_new';
    }

    #[Override]
    public function getCreateLabel(): TranslatableMessage
    {
        return new TranslatableMessage('client.intervention.add');
    }

    #[Override]
    public function getEmptyTitle(): TranslatableMessage
    {
        return new TranslatableMessage('client.intervention.empty.title');
    }

    #[Override]
    public function getEmptyDescription(): TranslatableMessage
    {
        return new TranslatableMessage('client.intervention.empty.description_all');
    }
}
