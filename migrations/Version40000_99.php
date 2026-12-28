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

use Augias\AccountingBundle\Form\Type\VatExemptGroundChoiceType;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

/**
 * Why a company charges no VAT becomes a setting. Those already here printed
 * the franchise wording: they stay on it until they say otherwise.
 */
final class Version40000_99 extends AbstractMigration
{
    private const string KEY = 'accounting/vat_exempt_ground';

    public function getDescription(): string
    {
        return 'Setting for why a company charges no VAT: franchise, or care';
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
                'setting_value' => 'franchise',
                'description' => 'accounting.settings.vat_exempt_ground.description',
                'field_type' => VatExemptGroundChoiceType::class,
                'form_options' => '{"label":"accounting.settings.vat_exempt_ground.label"}',
                'default_value' => 'franchise',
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
