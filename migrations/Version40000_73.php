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

use Augias\SaasBundle\Entity\ServiceAnnouncement;
use Augias\SaasBundle\Entity\ServiceAnnouncementDelivery;
use Augias\UserBundle\Entity\User;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use SolidWorx\Platform\SaasBundle\Entity\Plan;

/**
 * Maintenances and incidents the hosted service announces to its customers.
 *
 * Hosted deployments only, as Version40000_67: without the SaaS tables this
 * does nothing, and the entities are not mapped either.
 */
final class Version40000_73 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Announce maintenances and incidents of the hosted service';
    }

    public function up(Schema $schema): void
    {
        if (! $schema->hasTable(Plan::TABLE_NAME)) {
            return;
        }

        $announcement = $schema->createTable(ServiceAnnouncement::TABLE_NAME);
        $announcement->addColumn('id', 'ulid', ['notnull' => true]);
        $announcement->addColumn('kind', Types::STRING, ['length' => 20, 'notnull' => true]);
        $announcement->addColumn('title', Types::STRING, ['length' => ServiceAnnouncement::TITLE_LENGTH, 'notnull' => true]);
        $announcement->addColumn('message', Types::TEXT, ['notnull' => true]);
        $announcement->addColumn('starts_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $announcement->addColumn('ends_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $announcement->addColumn('shown_from', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $announcement->addColumn('emailed', Types::BOOLEAN, ['notnull' => true]);
        $announcement->addColumn('created_by', Types::STRING, ['length' => 255, 'notnull' => true]);
        $announcement->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $announcement->addColumn('closed_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $announcement->addColumn('closed_by', Types::STRING, ['length' => 255, 'notnull' => false]);
        $announcement->addColumn('closing_message', Types::TEXT, ['notnull' => false]);
        $announcement->setPrimaryKey(['id']);

        $delivery = $schema->createTable(ServiceAnnouncementDelivery::TABLE_NAME);
        $delivery->addColumn('id', 'ulid', ['notnull' => true]);
        $delivery->addColumn('announcement_id', 'ulid', ['notnull' => true]);
        $delivery->addColumn('user_id', 'ulid', ['notnull' => true]);
        $delivery->addColumn('part', Types::STRING, ['length' => 10, 'notnull' => true]);
        $delivery->addColumn('sent_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $delivery->addColumn('failed_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $delivery->setPrimaryKey(['id']);
        $delivery->addUniqueIndex(['announcement_id', 'user_id', 'part']);
        $delivery->addIndex(['announcement_id']);
        $delivery->addIndex(['user_id']);
        $delivery->addForeignKeyConstraint(ServiceAnnouncement::TABLE_NAME, ['announcement_id'], ['id'], ['onDelete' => 'CASCADE']);
        $delivery->addForeignKeyConstraint(User::TABLE_NAME, ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        foreach ([ServiceAnnouncementDelivery::TABLE_NAME, ServiceAnnouncement::TABLE_NAME] as $table) {
            if ($schema->hasTable($table)) {
                $schema->dropTable($table);
            }
        }
    }
}
