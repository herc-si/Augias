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

use Augias\McpBundle\Entity\ConsentGrant;
use Augias\McpBundle\Entity\McpAccessToken;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * An MCP connection may cover every company of the person who made it. Those
 * already made keep to the company they were agreed for.
 */
final class Version40000_92 extends AbstractMigration
{
    private const array TABLES = [ConsentGrant::TABLE_NAME, McpAccessToken::TABLE_NAME];

    public function getDescription(): string
    {
        return 'One MCP connection for all the companies of a person';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $schema->getTable($table)->addColumn('all_companies', Types::BOOLEAN, ['notnull' => true, 'default' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $schema->getTable($table)->dropColumn('all_companies');
        }
    }
}
