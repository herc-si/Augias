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

use Augias\CoreBundle\Generator\BillingIdGenerator\AutoIncrementIdGenerator;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Uid\Ulid;
use function json_encode;

/**
 * Where a series starts and how many digits its numbers have, given to the
 * companies that already exist for invoices, quotes and credit notes.
 *
 * Both are given the value that changes nothing: a first number of 1 (and it
 * is only read while a series is empty anyway) and a single digit, so numbers
 * already issued as FACT-12-2026 are not followed by FACT-0013-2026. A company
 * created from now on is seeded with 4 digits instead, by NumberingConfig.
 */
final class Version40000_70 extends AbstractMigration
{
    private const array SERIES = ['invoice', 'quote', 'credit_note'];

    public function getDescription(): string
    {
        return 'First number and number of digits of each numbering series';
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
            foreach (self::SERIES as $series) {
                $this->add($company, $series . '/id_generation/first_number', 'settings.page.numbering.first_number_help', ['min' => 1]);
                $this->add($company, $series . '/id_generation/digits', 'settings.page.numbering.digits_help', ['min' => 1, 'max' => AutoIncrementIdGenerator::MAX_DIGITS]);
            }
        }
    }

    /**
     * @throws Exception
     */
    public function postDown(Schema $schema): void
    {
        foreach (self::SERIES as $series) {
            $this->connection->delete('app_config', ['setting_key' => $series . '/id_generation/first_number']);
            $this->connection->delete('app_config', ['setting_key' => $series . '/id_generation/digits']);
        }
    }

    /**
     * @param array<string, int> $attr
     *
     * @throws Exception
     */
    private function add(mixed $company, string $key, string $description, array $attr): void
    {
        if (false !== $this->connection->fetchOne('SELECT 1 FROM app_config WHERE company_id = ? AND setting_key = ?', [$company, $key])) {
            return;
        }

        // Through UlidType: binary on MySQL and SQLite, a uuid on PostgreSQL.
        $this->connection->insert('app_config', [
            'id' => new Ulid(),
            'company_id' => $company,
            'setting_key' => $key,
            'setting_value' => '1',
            'description' => $description,
            'field_type' => IntegerType::class,
            'form_options' => json_encode(['attr' => $attr]),
            'default_value' => '1',
        ], ['id' => UlidType::NAME]);
    }
}
