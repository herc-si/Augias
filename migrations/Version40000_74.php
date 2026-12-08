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

use Augias\ElectronicInvoicingBundle\Entity\ReformDate;
use Augias\ElectronicInvoicingBundle\Form\Type\EReportingSwitchType;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function is_string;
use function json_encode;
use function substr;

/**
 * Reporting sales to private individuals becomes a choice of the company,
 * and the dates of the reform can be moved.
 *
 * A company with a platform in use already reports, since the day it
 * connected it: it goes on, from that same day. The others start with the
 * switch off, as a new company does.
 */
final class Version40000_74 extends AbstractMigration
{
    private const string KEY = 'invoice/ereporting_since';

    public function getDescription(): string
    {
        return 'Switch for reporting sales to private individuals, and the dates of the e-invoicing reform';
    }

    public function up(Schema $schema): void
    {
        $date = $schema->createTable(ReformDate::TABLE_NAME);
        $date->addColumn('id', 'ulid', ['notnull' => true]);
        $date->addColumn('milestone', Types::STRING, ['length' => 20, 'notnull' => true]);
        $date->addColumn('required_on', Types::DATE_IMMUTABLE, ['notnull' => true]);
        $date->addColumn('changed_by', Types::STRING, ['length' => 255, 'notnull' => true]);
        $date->addColumn('changed_at', Types::DATETIME_IMMUTABLE, ['notnull' => true]);
        $date->setPrimaryKey(['id']);
        $date->addUniqueIndex(['milestone']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable(ReformDate::TABLE_NAME);
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        $companies = $this->connection->fetchAllAssociative(
            'SELECT c.id AS company, MIN(s.created) AS connected FROM companies c LEFT JOIN einvoicing_provider_setting s ON s.company_id = c.id AND s.active = ? GROUP BY c.id',
            [true],
            [Types::BOOLEAN],
        );

        foreach ($companies as $row) {
            if (false !== $this->connection->fetchOne('SELECT 1 FROM app_config WHERE company_id = ? AND setting_key = ?', [$row['company'], self::KEY])) {
                continue;
            }

            // Through UlidType: binary on MySQL and SQLite, a uuid on PostgreSQL.
            $this->connection->insert('app_config', [
                'id' => new Ulid(),
                'company_id' => $row['company'],
                'setting_key' => self::KEY,
                'setting_value' => is_string($row['connected']) ? substr($row['connected'], 0, 10) : null,
                'description' => 'einvoicing.ereporting.switch.help',
                'field_type' => EReportingSwitchType::class,
                'form_options' => json_encode(['label' => 'einvoicing.ereporting.switch.label']),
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
