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
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Uid\Ulid;
use function json_encode;

/**
 * The usual markup, given empty to the companies that already exist: the
 * assistant asks for one until it is set.
 */
final class Version40000_82 extends AbstractMigration
{
    /** As QuoteBundle\Config\ConfigProvider has them on this day. */
    private const string KEY = 'quote/default_markup';

    private const array OPTIONS = ['input' => 'string', 'scale' => 2, 'html5' => true, 'attr' => ['min' => 1, 'max' => 100, 'step' => '0.01', 'placeholder' => '1.4']];

    public function getDescription(): string
    {
        return 'Usual markup setting for quotes';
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
                'setting_value' => null,
                'description' => null,
                'field_type' => NumberType::class,
                'form_options' => json_encode(self::OPTIONS),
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
