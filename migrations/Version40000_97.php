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

use Augias\AccountingBundle\Entity\BankTransaction;
use Augias\AccountingBundle\Entity\LedgerEntry;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;

/**
 * A bank line may be tied to an entry of the books, with no document behind it.
 */
final class Version40000_97 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ledger entry a bank line was filed as';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(BankTransaction::TABLE_NAME);
        $table->addColumn('ledger_entry_id', UlidType::NAME, ['notnull' => false]);
        $table->addIndex(['ledger_entry_id']);
        $table->addForeignKeyConstraint(LedgerEntry::TABLE_NAME, ['ledger_entry_id'], ['id'], ['onDelete' => 'SET NULL']);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(BankTransaction::TABLE_NAME)->dropColumn('ledger_entry_id');
    }
}
