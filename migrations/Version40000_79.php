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

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * The French rate of the VAT a company accounts for itself on a purchase
 * from a business abroad. Empty for every purchase so far: read as the
 * standard rate.
 */
final class Version40000_79 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rate of the VAT accounted for by the buyer on a purchase from abroad';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('bills')->addColumn('reverse_charge_rate', Types::STRING, ['length' => 8, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('bills')->dropColumn('reverse_charge_rate');
    }
}
