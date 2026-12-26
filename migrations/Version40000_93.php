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

use Augias\CoreBundle\Entity\ErrorRecord;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * An error someone has looked into can be marked as reviewed, and comes back
 * on its own when it happens again.
 */
final class Version40000_93 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember who reviewed an error of the journal, and when';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(ErrorRecord::TABLE_NAME);
        $table->addColumn('reviewed_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('reviewed_by', Types::STRING, ['length' => 180, 'notnull' => false]);
        $table->addColumn('reviewed_occurrences', Types::INTEGER, ['notnull' => false]);
        $table->addColumn('review_note', Types::TEXT, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(ErrorRecord::TABLE_NAME);

        foreach (['reviewed_at', 'reviewed_by', 'reviewed_occurrences', 'review_note'] as $column) {
            $table->dropColumn($column);
        }
    }
}
