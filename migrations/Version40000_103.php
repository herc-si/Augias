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

use Augias\CatalogBundle\Entity\Product;
use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Entity\InterventionSupply;
use Augias\CoreBundle\Doctrine\Type\QuantityType;
use Augias\CoreBundle\Entity\Company;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Products used and hours spent on an intervention.
 */
final class Version40000_103 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Products used and hours spent on an intervention';
    }

    public function up(Schema $schema): void
    {
        $supplies = $schema->createTable(InterventionSupply::TABLE_NAME);
        $supplies->addColumn('id', 'ulid', ['notnull' => true]);
        $supplies->addColumn('company_id', 'ulid', ['notnull' => true]);
        $supplies->addColumn('intervention_id', 'ulid', ['notnull' => true]);
        $supplies->addColumn('product_id', 'ulid', ['notnull' => false]);
        $supplies->addColumn('description', Types::STRING, ['length' => 255, 'notnull' => true]);
        $supplies->addColumn('quantity', QuantityType::NAME, ['precision' => 20, 'scale' => 6, 'notnull' => true]);
        $supplies->addColumn('unit', Types::STRING, ['length' => 16, 'notnull' => true]);
        $supplies->setPrimaryKey(['id']);
        $supplies->addIndex(['company_id']);
        $supplies->addIndex(['intervention_id']);
        $supplies->addIndex(['product_id']);
        $supplies->addForeignKeyConstraint(Company::TABLE_NAME, ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $supplies->addForeignKeyConstraint(Intervention::TABLE_NAME, ['intervention_id'], ['id'], ['onDelete' => 'CASCADE']);
        $supplies->addForeignKeyConstraint(Product::TABLE_NAME, ['product_id'], ['id'], ['onDelete' => 'SET NULL']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable(InterventionSupply::TABLE_NAME);
    }
}
