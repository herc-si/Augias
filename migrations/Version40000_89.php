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

use Augias\CoreBundle\Entity\CompanyCoverage;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * When an agency's subscription stops paying for a company it handed over to
 * its manager.
 */
final class Version40000_89 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Give an end to the cover of a company handed over to someone else';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(CompanyCoverage::TABLE_NAME);
        $table->addColumn('ends_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('warned_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(CompanyCoverage::TABLE_NAME);
        $table->dropColumn('ends_at');
        $table->dropColumn('warned_at');
    }
}
