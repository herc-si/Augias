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

use Carbon\CarbonImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;
use function serialize;
use function str_starts_with;

/**
 * A cheque could not be recorded: only cash, bank transfer and credit were
 * offered, though a cheque is still how many private customers pay a
 * tradesman (recette du 21/12/2026). New companies get it from DefaultData;
 * this gives it to the others, named in the company's language.
 */
final class Version40000_86 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cheque as an offline payment method for every company';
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
        $now = CarbonImmutable::now();

        foreach ($this->connection->fetchFirstColumn('SELECT id FROM companies') as $company) {
            if (false !== $this->connection->fetchOne('SELECT 1 FROM payment_methods WHERE company_id = ? AND gateway_name = ?', [$company, 'check'])) {
                continue;
            }

            $locale = (string) $this->connection->fetchOne('SELECT setting_value FROM app_config WHERE company_id = ? AND setting_key = ?', [$company, 'system/company/locale']);

            // Through UlidType: binary on MySQL and SQLite, a uuid on PostgreSQL.
            $this->connection->insert('payment_methods', [
                'id' => new Ulid(),
                'company_id' => $company,
                'name' => str_starts_with($locale, 'fr') ? 'Chèque' : 'Cheque',
                'gateway_name' => 'check',
                'factory' => 'offline',
                'config' => serialize([]),
                'internal' => true,
                'enabled' => true,
                'created' => $now,
                'updated' => $now,
            ], [
                'id' => UlidType::NAME,
                'internal' => ParameterType::BOOLEAN,
                'enabled' => ParameterType::BOOLEAN,
                'created' => Types::DATETIME_IMMUTABLE,
                'updated' => Types::DATETIME_IMMUTABLE,
            ]);
        }
    }

    /**
     * Only the ones no payment was recorded with.
     *
     * @throws Exception
     */
    public function postDown(Schema $schema): void
    {
        $this->connection->executeStatement(
            'DELETE FROM payment_methods WHERE gateway_name = ? AND id NOT IN (SELECT method_id FROM payments WHERE method_id IS NOT NULL)',
            ['check'],
        );
    }
}
