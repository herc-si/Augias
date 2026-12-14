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

use Augias\McpBundle\Entity\AssistantEvent;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * What the assistant's calls used — the model, its tokens, the seconds of a
 * dictation — kept in its journal for the operator's console to price.
 * Earlier lines have none: their usage was never counted.
 */
final class Version40000_83 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Model, tokens and audio length in the assistant's journal";
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(AssistantEvent::TABLE_NAME);
        $table->addColumn('model', Types::STRING, ['length' => 64, 'notnull' => false]);
        $table->addColumn('input_tokens', Types::INTEGER, ['notnull' => false]);
        $table->addColumn('output_tokens', Types::INTEGER, ['notnull' => false]);
        $table->addColumn('audio_seconds', Types::INTEGER, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable(AssistantEvent::TABLE_NAME);

        foreach (['model', 'input_tokens', 'output_tokens', 'audio_seconds'] as $column) {
            $table->dropColumn($column);
        }
    }
}
