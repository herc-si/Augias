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
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * A purchase records the day it reached the company, and the list is sorted
 * on it. Purchases already there take the day their electronic invoice was
 * fetched, or else the day they were entered.
 */
final class Version40000_69 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Purchases: the day they were received';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable(Bill::TABLE_NAME)
            ->addColumn('received_date', Types::DATE_IMMUTABLE, ['notnull' => false]);
    }

    public function postUp(Schema $schema): void
    {
        // DATE() works the same on SQLite, MySQL and PostgreSQL.
        $this->connection->executeStatement(sprintf(
            'UPDATE %1$s SET received_date = DATE(COALESCE((SELECT r.created FROM %2$s r WHERE r.id = %1$s.electronic_invoice_receipt_id), %1$s.created)) WHERE received_date IS NULL',
            Bill::TABLE_NAME,
            ElectronicInvoiceReceipt::TABLE_NAME,
        ));
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(Bill::TABLE_NAME)->dropColumn('received_date');
    }
}
