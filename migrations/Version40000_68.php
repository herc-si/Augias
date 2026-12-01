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

namespace DoctrineMigrations;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Entity\BillCreditAllocation;
use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * Supplier credit notes: a purchase can now be a credit note, tied to the
 * purchase it corrects, and used — set against purchases or paid back.
 * A received electronic invoice keeps the number of the invoice it corrects
 * (BT-25), which is how a credit note finds its purchase.
 */
final class Version40000_68 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supplier credit notes: set against purchases, or paid back';
    }

    public function up(Schema $schema): void
    {
        $bills = $schema->getTable(Bill::TABLE_NAME);
        $bills->addColumn('kind', Types::STRING, ['length' => 20, 'notnull' => true, 'default' => 'invoice']);
        $bills->addColumn('credited_bill_id', UlidType::NAME, ['notnull' => false]);
        $bills->addIndex(['credited_bill_id']);
        $bills->addForeignKeyConstraint(Bill::TABLE_NAME, ['credited_bill_id'], ['id'], ['onDelete' => 'SET NULL']);

        $receipts = $schema->getTable(ElectronicInvoiceReceipt::TABLE_NAME);
        $receipts->addColumn('preceding_invoice_number', Types::STRING, ['length' => 255, 'notnull' => false]);

        $table = $schema->createTable(BillCreditAllocation::TABLE_NAME);
        $table->addColumn('id', UlidType::NAME);
        $table->addColumn('credit_note_id', UlidType::NAME);
        $table->addColumn('bill_id', UlidType::NAME, ['notnull' => false]);
        $table->addColumn('kind', Types::STRING, ['length' => 20]);
        $table->addColumn('amount', Types::BIGINT);
        $table->addColumn('allocated_on', Types::DATE_IMMUTABLE);
        $table->addColumn('notes', Types::TEXT, ['notnull' => false]);
        $table->addColumn('created', Types::DATETIME_IMMUTABLE);
        $table->addColumn('updated', Types::DATETIME_IMMUTABLE);
        $table->addColumn('company_id', UlidType::NAME);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['credit_note_id']);
        $table->addIndex(['bill_id']);
        $table->addIndex(['company_id']);
        $table->addForeignKeyConstraint(Bill::TABLE_NAME, ['credit_note_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint(Bill::TABLE_NAME, ['bill_id'], ['id'], ['onDelete' => 'SET NULL']);
        $table->addForeignKeyConstraint(Company::TABLE_NAME, ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable(BillCreditAllocation::TABLE_NAME);

        $receipts = $schema->getTable(ElectronicInvoiceReceipt::TABLE_NAME);
        $receipts->dropColumn('preceding_invoice_number');

        $bills = $schema->getTable(Bill::TABLE_NAME);
        foreach ($bills->getForeignKeys() as $name => $foreignKey) {
            if (['credited_bill_id'] === $foreignKey->getLocalColumns()) {
                $bills->removeForeignKey($name);
            }
        }
        $bills->dropColumn('credited_bill_id');
        $bills->dropColumn('kind');
    }
}
