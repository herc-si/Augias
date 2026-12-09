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

use Augias\ElectronicInvoicingBundle\Form\Type\EReportingSwitchType;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function json_encode;

/**
 * The switch for reporting purchases from businesses abroad, off for
 * everyone: nothing reported them until now, and switching on the sales
 * abroad did not ask for them.
 */
final class Version40000_78 extends AbstractMigration
{
    private const string KEY = 'invoice/ereporting_purchases_abroad_since';

    public function getDescription(): string
    {
        return 'Switch for reporting purchases from businesses abroad';
    }

    public function up(Schema $schema): void
    {
        // Settings only, see postUp().
    }

    public function down(Schema $schema): void
    {
        // Settings only, see postDown().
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
                'setting_value' => null,
                'description' => 'einvoicing.ereporting.switch_purchases_abroad.help',
                'field_type' => EReportingSwitchType::class,
                'form_options' => json_encode(['label' => 'einvoicing.ereporting.switch_purchases_abroad.label']),
                'default_value' => null,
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
