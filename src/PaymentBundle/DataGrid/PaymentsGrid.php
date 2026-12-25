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

namespace Augias\PaymentBundle\DataGrid;

use Augias\DataGridBundle\Attributes\AsDataGrid;
use Augias\DataGridBundle\Grid;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\DateTimeColumn;
use Augias\DataGridBundle\GridBuilder\Column\MoneyColumn;
use Augias\DataGridBundle\GridBuilder\Column\PhoneSlot;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Augias\DataGridBundle\GridBuilder\Filter\ChoiceFilter;
use Augias\DataGridBundle\GridBuilder\Filter\DateRangeFilter;
use Augias\DataGridBundle\GridBuilder\Filter\EntityFilter;
use Augias\DataGridBundle\GridBuilder\Query;
use Augias\DataGridBundle\Source\ORMSource;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Override;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Translation\TranslatableMessage;
use function array_key_exists;

/**
 * @see \Augias\PaymentBundle\Tests\DataGrid\PaymentsGridTest
 */
#[AsDataGrid(name: 'payments_grid', title: 'Payments')]
final class PaymentsGrid extends Grid
{
    public function entityFQCN(): string
    {
        return Payment::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        return [
            StringColumn::new('invoice')
                ->phone(PhoneSlot::Detail)
                ->cellClass('col-number')
                ->label('payment.grid.invoice_number')
                ->searchIn('invoice.invoiceId')
                ->formatValue(static function (Invoice $invoice) {
                    try {
                        return $invoice->getInvoiceId();
                    } catch (EntityNotFoundException) {
                        return null;
                    }
                })
                ->linkToRoute('_invoices_view', ['id' => 'invoice.id']),
            StringColumn::new('client')
                ->cellClass('col-name')
                ->phone(PhoneSlot::Title)
                ->label('payment.grid.client')
                ->searchIn('client.name')
                ->linkToRoute('_clients_view', ['id' => 'client.id']),
            StringColumn::new('method')
                ->phone(PhoneSlot::Detail)
                ->label('payment.grid.method')
                ->searchable(false)
                ->linkToRoute('_payment_settings_index', ['method' => 'method.gatewayName'])
                ->filter(
                    EntityFilter::new(PaymentMethod::class, 'method', 'name')
                        ->multiple()
                ),
            StringColumn::new('status')
                ->phone(PhoneSlot::Status)
                ->label('payment.grid.status')
                ->twigFunction('payment_label')
                ->filter(ChoiceFilter::new('status', array_column(array_map(static fn (PaymentStatus $s): array => [$s->value, 'status.' . $s->value], PaymentStatus::cases()), 1, 0))->multiple()),
            DateTimeColumn::new('completed')
                ->phone(PhoneSlot::Detail)
                ->label('payment.grid.completed_date')
                ->width('long')
                ->filter(new DateRangeFilter('completed')),
            StringColumn::new('message')
                ->hiddenByDefault()
                ->label('payment.grid.message'),
            MoneyColumn::new('amount')
                ->phone(PhoneSlot::Amount)
                ->label('payment.grid.amount')
                ->searchable(false)
                ->sortableField('totalAmount'),
            DateTimeColumn::new('created')
                ->hiddenByDefault()
                ->label('payment.grid.created')
                ->width('long')
                ->filter(new DateRangeFilter('created')),
        ];
    }

    #[Override]
    public function query(EntityManagerInterface $entityManager, Query $query): Query
    {
        $query = parent::query($entityManager, $query);

        if (array_key_exists('client_id', $this->context) && null !== $this->context['client_id']) {
            $query
                ->getQueryBuilder()
                ->where(ORMSource::ALIAS . '.client = :client_id')
                ->setParameter('client_id', $this->context['client_id'], UlidType::NAME);
        }

        if (array_key_exists('invoice_id', $this->context) && null !== $this->context['invoice_id']) {
            $query
                ->getQueryBuilder()
                ->where(ORMSource::ALIAS . '.invoice = :invoice_id')
                ->setParameter('invoice_id', $this->context['invoice_id'], UlidType::NAME);
        }

        return $query;
    }

    // Payments are not created directly - they arrive when a client pays an
    // invoice. So the first-run CTA points at invoice creation (the actual next
    // step) rather than leaving the empty state a dead end with no action.
    public function getCreateRoute(): string
    {
        return '_invoices_create';
    }

    #[Override]
    public function getCreateLabel(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.payment.create');
    }

    #[Override]
    public function getEmptyTitle(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.payment.title');
    }

    #[Override]
    public function getEmptyDescription(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.payment.description');
    }
}
