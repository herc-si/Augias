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

use Augias\InvoiceBundle\Entity\CreditNoteAllocation;
use Augias\PaymentBundle\Entity\Payment;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * Which payment a refund gives back.
 */
final class Version40000_100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Payment given back by a credit note refund';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(CreditNoteAllocation::TABLE_NAME);
        $table->addColumn('payment_id', UlidType::NAME, ['notnull' => false]);
        $table->addIndex(['payment_id'], 'idx_allocation_payment');
        $table->addForeignKeyConstraint(Payment::TABLE_NAME, ['payment_id'], ['id'], ['onDelete' => 'SET NULL']);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(CreditNoteAllocation::TABLE_NAME)->dropColumn('payment_id');
    }
}
