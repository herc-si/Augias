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

use Augias\AccountingBundle\AccountingSettings;
use Augias\AccountingBundle\Form\Type\LockDateType;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use function date;
use function json_encode;

/**
 * The lock date gets a field of its own, which refuses a period not yet
 * ended. One set in the future already is let go: read as the end of the
 * year, 31/12/2026 shut the quarter being kept (21/12/2026). A period that was
 * closed stays shut by its closing, whatever the date.
 */
final class Version40000_88 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lock date: its own field type, and no date in the future';
    }

    public function up(Schema $schema): void
    {
        // Data only — see postUp().
    }

    public function down(Schema $schema): void
    {
        // Data only — see postDown().
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        $this->connection->update(
            'app_config',
            ['field_type' => LockDateType::class, 'form_options' => json_encode(['label' => 'accounting.settings.lock_date.label'])],
            ['setting_key' => AccountingSettings::LOCK_DATE],
        );

        // Compared as text: the value is stored as Y-m-d.
        $this->connection->executeStatement(
            'UPDATE app_config SET setting_value = NULL WHERE setting_key = ? AND setting_value > ?',
            [AccountingSettings::LOCK_DATE, date('Y-m-d')],
        );
    }

    /**
     * @throws Exception
     */
    public function postDown(Schema $schema): void
    {
        $this->connection->update(
            'app_config',
            ['field_type' => DateType::class, 'form_options' => json_encode(['label' => 'accounting.settings.lock_date.label', 'input' => 'string', 'widget' => 'single_text'])],
            ['setting_key' => AccountingSettings::LOCK_DATE],
        );
    }
}
