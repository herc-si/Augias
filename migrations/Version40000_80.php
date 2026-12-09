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
 * The size the register of companies gives a company (PME, ETI, GE): a
 * mid-sized or large one reports its sales a year before a small one. Empty
 * for every company so far: read as a small one.
 */
final class Version40000_80 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Size of the company in the register of companies (PME, ETI, GE), which sets when e-reporting is compulsory';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('companies')->addColumn('size_category', Types::STRING, ['length' => 8, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('companies')->dropColumn('size_category');
    }
}
