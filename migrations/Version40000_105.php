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
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Uid\Ulid;

/**
 * Whether short lets were already past the yearly amount they owe no social
 * contributions up to, an earlier year. Not until the company says so.
 */
final class Version40000_105 extends AbstractMigration
{
    private const string KEY = 'accounting/fr_micro/holiday_let_affiliated';

    public function getDescription(): string
    {
        return 'Setting for short lets already affiliated to Urssaf';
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
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM companies') as $company) {
            if (false !== $this->connection->fetchOne('SELECT 1 FROM app_config WHERE company_id = ? AND setting_key = ?', [$company, self::KEY])) {
                continue;
            }

            // Through UlidType: binary on MySQL and SQLite, a uuid on PostgreSQL.
            $this->connection->insert('app_config', [
                'id' => new Ulid(),
                'company_id' => $company,
                'setting_key' => self::KEY,
                'setting_value' => '0',
                'description' => 'accounting.settings.holiday_let_affiliated.description',
                'field_type' => CheckboxType::class,
                'form_options' => '{"label":"accounting.settings.holiday_let_affiliated.label"}',
                'default_value' => '0',
            ], ['id' => UlidType::NAME]);
        }
    }

    /**
     * @throws Exception
     */
    public function postDown(Schema $schema): void
    {
        $this->connection->delete('app_config', ['setting_key' => self::KEY]);
    }
}
