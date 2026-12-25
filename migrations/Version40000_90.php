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
use Augias\McpBundle\Entity\McpToolCall;
use Augias\UserBundle\Entity\User;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version40000_90 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal of the tools connected applications call over MCP';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable(McpToolCall::TABLE_NAME);
        $table->addColumn('id', 'ulid', ['notnull' => true]);
        $table->addColumn('company_id', 'ulid', ['notnull' => true]);
        $table->addColumn('user_id', 'ulid', ['notnull' => false]);
        $table->addColumn('application', Types::STRING, ['length' => 191, 'notnull' => true]);
        $table->addColumn('tool', Types::STRING, ['length' => 64, 'notnull' => true]);
        $table->addColumn('failed', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
        $table->addColumn('occurred_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $table->setPrimaryKey(['id']);

        // The page asks for one member's latest in a company, the purge only
        // about age; the plain ones back the foreign keys.
        $table->addIndex(['company_id', 'user_id', 'occurred_at'], 'mcp_tool_calls_company_user_time');
        $table->addIndex(['occurred_at'], 'mcp_tool_calls_time');
        $table->addIndex(['company_id']);
        $table->addIndex(['user_id']);

        $table->addForeignKeyConstraint(Company::TABLE_NAME, ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint(User::TABLE_NAME, ['user_id'], ['id'], ['onDelete' => 'SET NULL']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable(McpToolCall::TABLE_NAME);
    }
}
