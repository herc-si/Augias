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

use Augias\AccountingBundle\Entity\LedgerEntry;
use Augias\BillBundle\Entity\Bill;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Whether a purchase from Stripe is for the fees already counted.
 */
final class Version40000_101 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Purchases from Stripe: the fees already counted, or another service';
    }

    public function up(Schema $schema): void
    {
        foreach ([Bill::TABLE_NAME, LedgerEntry::TABLE_NAME] as $table) {
            $schema->getTable($table)->addColumn('stripe_fees', Types::BOOLEAN, ['notnull' => true, 'default' => true]);
        }
    }

    public function down(Schema $schema): void
    {
        foreach ([Bill::TABLE_NAME, LedgerEntry::TABLE_NAME] as $table) {
            $schema->getTable($table)->dropColumn('stripe_fees');
        }
    }
}
