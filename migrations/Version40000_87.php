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

use Augias\CoreBundle\Company\CompanyProfessionalInsurance;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Uid\Ulid;
use function json_encode;

/**
 * Seeds the professional insurance settings for companies that already
 * exist: new companies get them from SystemConfigProvider, and a setting with
 * no row cannot be saved (SettingsRepository::store() only updates).
 */
final class Version40000_87 extends AbstractMigration
{
    private const array SETTINGS = [
        CompanyProfessionalInsurance::KIND => 100,
        CompanyProfessionalInsurance::INSURER => 200,
        CompanyProfessionalInsurance::POLICY_NUMBER => 60,
        CompanyProfessionalInsurance::COVERAGE => 100,
    ];

    public function getDescription(): string
    {
        return 'Seed the professional insurance settings (decennial insurance)';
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
            foreach (self::SETTINGS as $key => $maxLength) {
                if (false !== $this->connection->fetchOne('SELECT 1 FROM app_config WHERE company_id = ? AND setting_key = ?', [$company, $key])) {
                    continue;
                }

                // Through UlidType: binary on MySQL and SQLite, a uuid on PostgreSQL,
                // which refuses the binary form.
                $this->connection->insert('app_config', [
                    'id' => new Ulid(),
                    'company_id' => $company,
                    'setting_key' => $key,
                    'setting_value' => null,
                    'description' => null,
                    'field_type' => TextType::class,
                    'form_options' => json_encode(['attr' => ['maxlength' => $maxLength]]),
                    'default_value' => null,
                ], ['id' => UlidType::NAME]);
            }
        }
    }

    /**
     * @throws Exception
     */
    public function postDown(Schema $schema): void
    {
        foreach (self::SETTINGS as $key => $maxLength) {
            $this->connection->delete('app_config', ['setting_key' => $key]);
        }
    }
}
