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

use Augias\DataGridBundle\Grid;
use Augias\DataGridBundle\GridBuilder\Action\Action;
use Augias\DataGridBundle\GridBuilder\Action\EditAction;
use Augias\DataGridBundle\GridBuilder\Action\ViewAction;
use Augias\DataGridBundle\GridBuilder\Batch\BatchAction;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\MoneyColumn;
use Augias\DataGridBundle\GridBuilder\Column\PhoneSlot;
use Augias\DataGridBundle\GridBuilder\Column\RelativeDateColumn;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Augias\DataGridBundle\GridBuilder\Filter\ChoiceFilter;
use Augias\DataGridBundle\GridBuilder\Filter\DateRangeFilter;
use Augias\DataGridBundle\GridBuilder\Query;
use Augias\DataGridBundle\Source\ORMSource;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\MoneyBundle\Calculator;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Doctrine\ORM\EntityManagerInterface;
use Money\Money;
use Override;
use function in_array;
use function sprintf;

abstract class BaseInvoiceGrid extends Grid
{
    public function __construct(
        protected readonly Calculator $calculator,
    ) {
    }

    public function entityFQCN(): string
    {
        return Invoice::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        return [
            // Default-visible: the columns needed to scan and act on a list of
            // invoices without scrolling. Everything below stays reachable via
            // the column-visibility picker, just not shown until asked for —
            // with all 11 columns visible at once the row actions were only
            // reachable after scrolling the table horizontally.
            StringColumn::new('invoiceId')
                ->phone(PhoneSlot::Detail)
                ->cellClass('col-number')
                ->label('invoice.grid.invoice_number')
                ->naturalSort(),
            StringColumn::new('client')
                ->cellClass('col-name')
                ->phone(PhoneSlot::Title)
                ->label('invoice.grid.client')
                ->searchIn('client.name')
                ->linkToRoute('_clients_view', ['id' => 'client.id']),
            StringColumn::new('status')
                ->phone(PhoneSlot::Status)
                ->label('invoice.grid.status')
                ->twigFunction('invoice_label')
                ->filter(ChoiceFilter::new('status', array_column(array_map(static fn (InvoiceStatus $s): array => [$s->value, 'status.' . $s->value], InvoiceStatus::cases()), 1, 0))->multiple()),
            MoneyColumn::new('total')
                ->phone(PhoneSlot::Amount)
                ->label('invoice.grid.total')
                ->formatValue(fn (BigNumber $value, Invoice $invoice) => new Money((string) $value, $invoice->getClient()?->getCurrency())),
            MoneyColumn::new('balance')
                ->phone(PhoneSlot::Note, 'datagrid.phone.left_to_pay', static fn (Invoice $invoice): bool => $invoice->getBalance()->isPositive() && ! $invoice->getBalance()->isEqualTo($invoice->getTotal()) && in_array($invoice->getStatus(), [InvoiceStatus::Pending, InvoiceStatus::Overdue], true))
                ->label('invoice.grid.balance')
                ->formatValue(fn (BigNumber $value, Invoice $invoice) => new Money((string) $value, $invoice->getClient()?->getCurrency())),
            RelativeDateColumn::new('due')
                ->phone(PhoneSlot::Detail, 'datagrid.phone.due', static fn (Invoice $invoice): bool => in_array($invoice->getStatus(), [InvoiceStatus::Draft, InvoiceStatus::Pending, InvoiceStatus::Overdue], true))
                ->label('invoice.grid.due_date')
                ->width('long')
                ->filter(new DateRangeFilter('due')),
            // Where the invoice stands on the e-invoicing platform — accepted,
            // disputed, refused — without opening it. Empty when it never
            // went out electronically: a private client, or no platform.
            StringColumn::new('electronicInvoiceSubmissions')
                ->cellClass('col-short')
                ->label('invoice.grid.electronic_status')
                ->searchable(false)
                ->sortable(false)
                ->twigFunction('einvoicing_latest_status_label'),

            // Hidden by default: secondary detail, one toggle away.
            RelativeDateColumn::new('invoiceDate')
                ->label('invoice.grid.invoice_date')
                ->width('long')
                ->filter(new DateRangeFilter('invoiceDate'))
                ->hiddenByDefault(),
            RelativeDateColumn::new('paidDate')
                ->label('invoice.grid.paid_date')
                ->width('long')
                ->filter(new DateRangeFilter('paidDate'))
                ->hiddenByDefault(),
            MoneyColumn::new('tax')
                ->label('invoice.grid.tax')
                ->formatValue(fn (BigNumber $value, Invoice $invoice) => new Money((string) $value, $invoice->getClient()?->getCurrency()))
                ->hiddenByDefault(),
            MoneyColumn::new('payableAmount')
                ->label('invoice.grid.payable')
                ->searchable(false)
                ->formatValue(function (BigNumber $value, Invoice $invoice): Money {
                    $client = $invoice->getClient();
                    // Render the explicit payable figure only when withholding is in
                    // play; otherwise mirror the grand total so the column stays
                    // meaningful for invoices without TDS-style deductions.
                    $withholding = $invoice->getWithholdingAmount();
                    $amount = $withholding->isPositive() ? $value : $invoice->getTotal();

                    return new Money((string) $amount, $client?->getCurrency());
                })
                ->hiddenByDefault(),
            MoneyColumn::new('discount.value')
                ->label('invoice.grid.discount')
                ->searchable(false)
                ->formatValue(function (float | BigNumber $value, Invoice $invoice): Money {
                    $discountAmount = $this->calculator->calculateDiscount($invoice);

                    return new Money((string) $discountAmount->toScale(0, RoundingMode::HalfUp), $invoice->getClient()?->getCurrency());
                })
                ->hiddenByDefault(),
        ];
    }

    /**
     * @return Action[]
     */
    #[Override]
    public function actions(): array
    {
        return [
            ViewAction::new('_invoices_view', ['id' => 'id']),
            EditAction::new('_invoices_edit', ['id' => 'id']),
        ];
    }

    #[Override]
    public function batchActions(): iterable
    {
        yield BatchAction::new('Delete')
            ->icon('trash')
            ->color('danger')
            ->action(static function (InvoiceRepository $repository, array $selectedItems): void {
                $repository->deleteInvoices($selectedItems);
            });
    }

    #[Override]
    public function query(EntityManagerInterface $entityManager, Query $query): Query
    {
        $queryBuilder = $query->getQueryBuilder();

        // Drafts first (no number yet), then the highest number first. By the
        // number rather than the date: the numbering is the order invoices were
        // issued in, and an invoice dated ahead (a Stripe test clock put two in
        // 2027 on app-test) jumped above every later one (Rémi, 03/12/2026).
        // The date only breaks a tie between drafts.
        //
        // A numbering that restarts at 1 each year sorts January's short
        // numbers under December's long ones until they catch up in length —
        // see \Augias\DataGridBundle\GridBuilder\Order\NumberedOrder.
        // DQL takes COALESCE in a select only, hence the hidden column.
        $queryBuilder->addSelect(sprintf('COALESCE(LENGTH(%s.invoiceId), 1000) AS HIDDEN numberLength', ORMSource::ALIAS));
        $queryBuilder->orderBy('numberLength', 'DESC');
        $queryBuilder->addOrderBy(ORMSource::ALIAS . '.invoiceId', 'DESC');
        $queryBuilder->addOrderBy(ORMSource::ALIAS . '.invoiceDate', 'DESC');

        return $query;
    }
}
