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

namespace Augias\ElectronicInvoicingBundle\DataGrid;

use Augias\DataGridBundle\Attributes\AsDataGrid;
use Augias\DataGridBundle\Grid;
use Augias\DataGridBundle\GridBuilder\Action\Action;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\DateTimeColumn;
use Augias\DataGridBundle\GridBuilder\Column\MoneyColumn;
use Augias\DataGridBundle\GridBuilder\Column\PhoneSlot;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Augias\DataGridBundle\GridBuilder\Filter\DateRangeFilter;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\ElectronicInvoicingBundle\Enum\ReceiptResponse;
use Override;
use Symfony\Component\Translation\TranslatableMessage;
use function in_array;
use function str_replace;
use function ucwords;

/**
 * @see \Augias\ElectronicInvoicingBundle\Tests\DataGrid\IncomingElectronicInvoiceGridTest
 */
#[AsDataGrid(name: 'einvoicing_incoming_grid', title: 'Received Electronic Invoices')]
final class IncomingElectronicInvoiceGrid extends Grid
{
    public function entityFQCN(): string
    {
        return ElectronicInvoiceReceipt::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        return [
            StringColumn::new('sellerName')
                ->phone(PhoneSlot::Title)
                ->label('einvoicing.grid.seller_name'),
            StringColumn::new('invoiceNumber')
                ->phone(PhoneSlot::Detail)
                ->cellClass('col-number')
                ->label('einvoicing.grid.invoice_number'),
            // A credit note never becomes a bill: said, so nobody waits for one.
            StringColumn::new('documentTypeCode')
                ->phone(PhoneSlot::Detail)
                ->label('einvoicing.grid.document_type')
                ->searchable(false)
                ->formatValue(static fn (?int $value): TranslatableMessage => new TranslatableMessage(
                    in_array($value, ElectronicInvoiceReceipt::CREDIT_NOTE_TYPE_CODES, true) ? 'einvoicing.document_type.credit_note' : 'einvoicing.document_type.invoice',
                )),
            StringColumn::new('provider')
                ->label('einvoicing.grid.provider')
                ->formatValue(static fn (string $value): string => ucwords(str_replace('_', ' ', $value))),
            DateTimeColumn::new('issueDate')
                ->phone(PhoneSlot::Detail)
                ->label('einvoicing.grid.issue_date')
                ->width('long')
                ->filter(new DateRangeFilter('issueDate')),
            MoneyColumn::new('amount')
                ->phone(PhoneSlot::Amount)
                ->label('einvoicing.grid.amount')
                ->searchable(false)
                ->sortableField('totalAmount'),
            // The company's answer, once given — the rest of the lifecycle is
            // the platform's business, and "received" says nothing new here.
            StringColumn::new('statusCode')
                ->phone(PhoneSlot::Status)
                ->label('einvoicing.grid.response')
                ->searchable(false)
                ->formatValue(static fn (?string $value): TranslatableMessage => new TranslatableMessage(
                    ReceiptResponse::tryFrom((string) $value)?->translationKey() ?? 'einvoicing.response.none',
                )),
            DateTimeColumn::new('created')
                ->label('einvoicing.grid.received')
                ->width('long')
                ->filter(new DateRangeFilter('created')),
        ];
    }

    /**
     * @return Action[]
     */
    #[Override]
    public function actions(): array
    {
        return [
            Action::new('_einvoicing_incoming_download', ['id' => 'id'])
                ->icon('download')
                ->label('Download'),
            // In view, not in the "…" menu: accepting or refusing is what a
            // received invoice is for, and nobody found it there.
            Action::new('_einvoicing_incoming_respond', ['id' => 'id'])
                ->icon('file-check')
                ->label('einvoicing.response.action'),
            // Idempotent: opens the existing Bill if this receipt was already
            // converted, otherwise creates one — see BillBundle\Action\CreateFromReceipt.
            Action::new('_bills_create_from_receipt', ['id' => 'id'])
                ->icon('receipt')
                ->label('Create Bill')
                ->inMenu(),
        ];
    }

    public function getCreateRoute(): ?string
    {
        // Received invoices arrive automatically from the active provider —
        // there's nothing for a user to manually create here, unlike every
        // other grid that links this to an add/create action.
        return null;
    }

    #[Override]
    public function getEmptyTitle(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.einvoicing_incoming.title');
    }

    #[Override]
    public function getEmptyDescription(): TranslatableMessage
    {
        return new TranslatableMessage('datagrid.empty.einvoicing_incoming.description');
    }
}
