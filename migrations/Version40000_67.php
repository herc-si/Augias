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

use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Entity\GiftedTime;
use Augias\SaasBundle\Entity\TrialInvitation;
use Augias\SaasBundle\Entity\TrialInvitationClaim;
use Augias\UserBundle\Entity\User;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use SolidWorx\Platform\SaasBundle\Entity\Plan;

/**
 * Time offered to a company (a promotion, loyalty, a service incident…) and
 * trial invitations, the links that open a trial on a given plan.
 *
 * Hosted deployments only. The SaaS tables are not created by migrations but
 * by the schema update of a SaaS install, so a self-hosted database has no
 * plan table to point at: there, this migration does nothing, as the entities
 * are not mapped either.
 */
final class Version40000_67 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Offer days, weeks or months to a company, and hand out trial invitations';
    }

    public function up(Schema $schema): void
    {
        if (! $schema->hasTable(Plan::TABLE_NAME)) {
            return;
        }

        $invitation = $schema->createTable(TrialInvitation::TABLE_NAME);
        $invitation->addColumn('id', 'ulid', ['notnull' => true]);
        $invitation->addColumn('code', Types::STRING, ['length' => 40, 'notnull' => true]);
        $invitation->addColumn('plan_id', 'ulid', ['notnull' => true]);
        $invitation->addColumn('amount', Types::INTEGER, ['notnull' => true]);
        $invitation->addColumn('unit', Types::STRING, ['length' => 10, 'notnull' => true]);
        $invitation->addColumn('reason', Types::STRING, ['length' => 30, 'notnull' => true]);
        $invitation->addColumn('label', Types::STRING, ['length' => 255, 'notnull' => true]);
        $invitation->addColumn('max_uses', Types::INTEGER, ['notnull' => false]);
        $invitation->addColumn('uses', Types::INTEGER, ['notnull' => true]);
        $invitation->addColumn('expires_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $invitation->addColumn('revoked_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $invitation->addColumn('created_by', Types::STRING, ['length' => 255, 'notnull' => true]);
        $invitation->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $invitation->setPrimaryKey(['id']);
        $invitation->addUniqueIndex(['code']);
        $invitation->addIndex(['plan_id']);
        $invitation->addForeignKeyConstraint(Plan::TABLE_NAME, ['plan_id'], ['id'], ['onDelete' => 'CASCADE']);

        $claim = $schema->createTable(TrialInvitationClaim::TABLE_NAME);
        $claim->addColumn('id', 'ulid', ['notnull' => true]);
        $claim->addColumn('user_id', 'ulid', ['notnull' => true]);
        $claim->addColumn('invitation_id', 'ulid', ['notnull' => true]);
        $claim->addColumn('claimed_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $claim->setPrimaryKey(['id']);
        $claim->addUniqueIndex(['user_id']);
        $claim->addIndex(['invitation_id']);
        $claim->addForeignKeyConstraint(User::TABLE_NAME, ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
        $claim->addForeignKeyConstraint(TrialInvitation::TABLE_NAME, ['invitation_id'], ['id'], ['onDelete' => 'CASCADE']);

        $gift = $schema->createTable(GiftedTime::TABLE_NAME);
        $gift->addColumn('id', 'ulid', ['notnull' => true]);
        $gift->addColumn('company_id', 'ulid', ['notnull' => true]);
        $gift->addColumn('plan_id', 'ulid', ['notnull' => false]);
        $gift->addColumn('invitation_id', 'ulid', ['notnull' => false]);
        $gift->addColumn('amount', Types::INTEGER, ['notnull' => true]);
        $gift->addColumn('unit', Types::STRING, ['length' => 10, 'notnull' => true]);
        $gift->addColumn('reason', Types::STRING, ['length' => 30, 'notnull' => true]);
        $gift->addColumn('comment', Types::TEXT, ['notnull' => false]);
        $gift->addColumn('granted_by', Types::STRING, ['length' => 255, 'notnull' => true]);
        $gift->addColumn('granted_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $gift->addColumn('previous_end', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $gift->addColumn('new_end', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $gift->addColumn('billed_by_stripe', Types::BOOLEAN, ['notnull' => true]);
        $gift->setPrimaryKey(['id']);
        $gift->addIndex(['company_id', 'granted_at']);
        $gift->addIndex(['plan_id']);
        $gift->addIndex(['invitation_id']);
        $gift->addForeignKeyConstraint(Company::TABLE_NAME, ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $gift->addForeignKeyConstraint(Plan::TABLE_NAME, ['plan_id'], ['id'], ['onDelete' => 'SET NULL']);
        $gift->addForeignKeyConstraint(TrialInvitation::TABLE_NAME, ['invitation_id'], ['id'], ['onDelete' => 'SET NULL']);
    }

    public function down(Schema $schema): void
    {
        foreach ([GiftedTime::TABLE_NAME, TrialInvitationClaim::TABLE_NAME, TrialInvitation::TABLE_NAME] as $table) {
            if ($schema->hasTable($table)) {
                $schema->dropTable($table);
            }
        }
    }
}
