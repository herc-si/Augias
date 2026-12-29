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

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\CoreBundle\Entity\Company;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Work done for a client, and its photographs.
 */
final class Version40000_102 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Interventions at a client, with photographs';
    }

    public function up(Schema $schema): void
    {
        $interventions = $schema->createTable(Intervention::TABLE_NAME);
        $interventions->addColumn('id', 'ulid', ['notnull' => true]);
        $interventions->addColumn('company_id', 'ulid', ['notnull' => true]);
        $interventions->addColumn('client_id', 'ulid', ['notnull' => true]);
        $interventions->addColumn('quote_id', 'ulid', ['notnull' => false]);
        $interventions->addColumn('invoice_id', 'ulid', ['notnull' => false]);
        $interventions->addColumn('title', Types::STRING, ['length' => 125, 'notnull' => true]);
        $interventions->addColumn('intervention_date', Types::DATE_IMMUTABLE, ['notnull' => true]);
        $interventions->addColumn('description', Types::TEXT, ['notnull' => false]);
        $interventions->addColumn('performed_by', Types::STRING, ['length' => 125, 'notnull' => false]);
        $interventions->addColumn('created', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $interventions->addColumn('updated', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $interventions->setPrimaryKey(['id']);
        $interventions->addIndex(['client_id', 'intervention_date'], 'idx_client_interventions_client_date');
        $interventions->addIndex(['company_id']);
        $interventions->addIndex(['client_id']);
        $interventions->addIndex(['quote_id']);
        $interventions->addIndex(['invoice_id']);
        $interventions->addForeignKeyConstraint(Company::TABLE_NAME, ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $interventions->addForeignKeyConstraint(Client::TABLE_NAME, ['client_id'], ['id'], ['onDelete' => 'CASCADE']);
        $interventions->addForeignKeyConstraint(Quote::TABLE_NAME, ['quote_id'], ['id'], ['onDelete' => 'SET NULL']);
        $interventions->addForeignKeyConstraint(Invoice::TABLE_NAME, ['invoice_id'], ['id'], ['onDelete' => 'SET NULL']);

        $photos = $schema->createTable(InterventionPhoto::TABLE_NAME);
        $photos->addColumn('id', 'ulid', ['notnull' => true]);
        $photos->addColumn('company_id', 'ulid', ['notnull' => true]);
        $photos->addColumn('intervention_id', 'ulid', ['notnull' => true]);
        $photos->addColumn('caption', Types::STRING, ['length' => 125, 'notnull' => false]);
        $photos->addColumn('filename', Types::STRING, ['length' => 255, 'notnull' => true]);
        $photos->addColumn('size', Types::INTEGER, ['notnull' => true]);
        $photos->addColumn('storage_path', Types::STRING, ['length' => 255, 'notnull' => true]);
        $photos->addColumn('thumbnail_path', Types::STRING, ['length' => 255, 'notnull' => true]);
        $photos->addColumn('created', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $photos->addColumn('updated', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $photos->setPrimaryKey(['id']);
        $photos->addIndex(['company_id']);
        $photos->addIndex(['intervention_id']);
        $photos->addForeignKeyConstraint(Company::TABLE_NAME, ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $photos->addForeignKeyConstraint(Intervention::TABLE_NAME, ['intervention_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable(InterventionPhoto::TABLE_NAME);
        $schema->dropTable(Intervention::TABLE_NAME);
    }
}
