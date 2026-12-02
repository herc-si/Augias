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

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The numbering strategy settings go: documents are only ever numbered in an
 * unbroken run now, and the field that offered random numbers, timestamps,
 * uuids and ulids is gone from the settings page.
 *
 * A row left behind would name a form type that no longer exists and break
 * the settings page. A company that had picked another strategy carries on
 * after the highest number its documents hold.
 */
final class Version40000_71 extends AbstractMigration
{
    private const array KEYS = [
        'invoice/id_generation/strategy',
        'quote/id_generation/strategy',
        'credit_note/id_generation/strategy',
    ];

    public function getDescription(): string
    {
        return 'Numbering strategy settings removed: documents are numbered in sequence only';
    }

    public function up(Schema $schema): void
    {
        // Data only — see postUp().
    }

    public function down(Schema $schema): void
    {
        // Nothing to put back: the code before this read a missing strategy
        // as the sequence, which is what every company now has.
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        foreach (self::KEYS as $key) {
            $this->connection->delete('app_config', ['setting_key' => $key]);
        }
    }
}
