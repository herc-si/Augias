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

use Augias\InvoiceBundle\Entity\CreditNote;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * The period of the invoices a global rebate answers to, for a credit note
 * that names no single invoice: it must still say what it corrects.
 */
final class Version40000_84 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Period of the invoices a credit note answers to, when no single invoice';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(CreditNote::TABLE_NAME);
        $table->addColumn('credited_period_start', Types::DATE_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('credited_period_end', Types::DATE_IMMUTABLE, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(CreditNote::TABLE_NAME);
        $table->dropColumn('credited_period_start');
        $table->dropColumn('credited_period_end');
    }
}
