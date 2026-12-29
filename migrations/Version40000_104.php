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
use Augias\ClientBundle\Entity\InterventionPhoto;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * The photographs shown to the client, and the catalogue entry time spent is
 * billed with. Neither is on for what is already there.
 */
final class Version40000_104 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Photographs shown to the client, and the rate of the time spent';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable(InterventionPhoto::TABLE_NAME)
            ->addColumn('client_visible', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
        $schema->getTable(Product::TABLE_NAME)
            ->addColumn('time_spent', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(InterventionPhoto::TABLE_NAME)->dropColumn('client_visible');
        $schema->getTable(Product::TABLE_NAME)->dropColumn('time_spent');
    }
}
