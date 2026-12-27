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

namespace Augias\AccountingBundle\DataGrid;

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\AccountingBundle\Enum\LedgerBook;
use Augias\AccountingBundle\Enum\TaxHeading;
use Augias\AccountingBundle\Service\AccountingProfileProvider;
use Augias\AccountingBundle\Service\CompanyBooks;
use Augias\DataGridBundle\Attributes\AsDataGrid;
use Augias\DataGridBundle\Grid;
use Augias\DataGridBundle\GridBuilder\Action\Action;
use Augias\DataGridBundle\GridBuilder\Action\EditAction;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\DateTimeColumn;
use Augias\DataGridBundle\GridBuilder\Column\MoneyColumn;
use Augias\DataGridBundle\GridBuilder\Column\PhoneSlot;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Augias\DataGridBundle\GridBuilder\Filter\ChoiceFilter;
use Augias\DataGridBundle\GridBuilder\Filter\DateRangeFilter;
use Augias\DataGridBundle\GridBuilder\Query;
use Augias\DataGridBundle\Source\ORMSource;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Override;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_key_exists;
use function is_string;

/**
 * One statutory book, shown as it has to read: chronological, with the
 * columns the register is required to carry — date, nature of the operation,
 * counterparty, supporting document, amount and method of settlement.
 *
 * Both books share this grid and are told apart by the `book` context, which
 * every route that renders it sets. Without one the grid would mix receipts and
 * purchases into a single list that is neither register.
 *
 * @see \Augias\AccountingBundle\Tests\Functional\AccountingPagesTest
 */
#[AsDataGrid(name: 'ledger_entry_grid', title: 'Ledger')]
final class LedgerEntryGrid extends Grid
{
    public function __construct(
        private readonly AccountingProfileProvider $profileProvider,
        private readonly CompanyBooks $books,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function entityFQCN(): string
    {
        return LedgerEntry::class;
    }

    /**
     * @return Column[]
     */
    #[Override]
    public function columns(): array
    {
        $columns = [
            StringColumn::new('sequenceNumber')
                ->label('accounting.entry.grid.number')
                ->searchable(false),
            DateTimeColumn::new('entryDate')
                ->phone(PhoneSlot::Detail)
                ->label('accounting.entry.grid.date')
                ->width('long')
                ->filter(new DateRangeFilter('entryDate')),
            StringColumn::new('label')
                ->phone(PhoneSlot::Title)
                ->label('accounting.entry.grid.label'),
            StringColumn::new('counterpartyName')
                ->cellClass('col-name')
                ->phone(PhoneSlot::Detail)
                ->label('accounting.entry.grid.counterparty'),
            StringColumn::new('documentReference')
                ->phone(PhoneSlot::Detail)
                ->cellClass('col-number')
                ->label('accounting.entry.grid.document_reference'),
            MoneyColumn::new('money')
                ->phone(PhoneSlot::Amount)
                ->label('accounting.entry.grid.amount')
                ->searchable(false)
                ->sortableField('amount'),
        ];

        $headings = $this->books->headings($this->profileProvider->forCompany(), $this->book());

        if ($headings !== []) {
            $choices = [];

            foreach ($headings as $heading) {
                $choices[$heading->value] = $this->translator->trans($heading->translationKey());
            }

            $columns[] = StringColumn::new('heading')
                ->phone(PhoneSlot::Detail)
                ->label('accounting.entry.form.heading')
                ->searchable(false)
                ->formatValue(fn (mixed $value): string => $value instanceof TaxHeading
                    ? $choices[$value->value] ?? $this->translator->trans($value->translationKey())
                    : $this->translator->trans('accounting.heading.none'))
                ->filter(new ChoiceFilter('heading', $choices));
        }

        // Only for a company that is in the scope of VAT: one in franchise en
        // base would read two permanently empty columns in the register it is
        // required to produce. Both books carry them — tax collected on one
        // side, tax paid to suppliers on the other.
        if (! $this->profileProvider->forCompany()->vatExempt) {
            $columns[] = MoneyColumn::new('netMoney')
                ->label('accounting.entry.grid.net')
                ->searchable(false)
                ->sortableField('netAmount');

            $columns[] = MoneyColumn::new('taxMoney')
                ->label('accounting.entry.grid.tax')
                ->searchable(false)
                ->sortableField('taxAmount');
        }

        return $columns;
    }

    /**
     * @return list<EditAction|Action>
     */
    #[Override]
    public function actions(): array
    {
        return [
            EditAction::new('_accounting_entry_edit', ['id' => 'id']),
        ];
    }

    #[Override]
    public function query(EntityManagerInterface $entityManager, Query $query): Query
    {
        $query = parent::query($entityManager, $query);

        $query->getQueryBuilder()
            ->andWhere(ORMSource::ALIAS . '.book = :book')
            ->setParameter('book', $this->book()->value)
            // The order the register is read and numbered in. Created is the
            // tie-break so two entries on the same day keep the order they were
            // written, which is the order they will be sealed in.
            ->orderBy(ORMSource::ALIAS . '.entryDate', 'DESC')
            ->addOrderBy(ORMSource::ALIAS . '.created', 'DESC');

        return $query;
    }

    /**
     * Which book is being rendered.
     *
     * Refused rather than guessed. This used to fall back to the revenue book
     * when the context was missing, and the context was missing — the page
     * computed it and the template never passed it on — so the purchase
     * register quietly showed receipts, and so did the expenses book, which is
     * how anyone noticed. A grid that shows a register other than the one
     * named above it is worse than a grid that refuses to render.
     */
    private function book(): LedgerBook
    {
        $book = array_key_exists('book', $this->context) ? $this->context['book'] : null;
        $ledgerBook = is_string($book) ? LedgerBook::tryFrom($book) : null;

        if (! $ledgerBook instanceof LedgerBook) {
            throw new LogicException('The ledger grid needs the book it renders: pass :context="ledger_entry_grid_context".');
        }

        return $ledgerBook;
    }
}
