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
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * An entry of a liberal profession's books says where it goes on the 2035.
 */
final class Version40000_96 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Heading of the form 2035 on ledger entries';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable(LedgerEntry::TABLE_NAME)->addColumn('heading', Types::STRING, ['length' => 30, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(LedgerEntry::TABLE_NAME)->dropColumn('heading');
    }
}
