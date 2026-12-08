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

use const ENT_HTML5;
use const ENT_QUOTES;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use function html_entity_decode;
use function sprintf;

/**
 * Names the forms stored as HTML ("Frites &amp; Co"), back to what was typed.
 *
 * A sealed ledger entry is left alone, its name is part of its hash; so is the
 * tax name of an issued document.
 */
final class Version40000_76 extends AbstractMigration
{
    /**
     * Table, column, and which rows.
     */
    private const array NAMES = [
        ['clients', 'name', '1 = 1'],
        ['contacts', 'firstName', '1 = 1'],
        ['contacts', 'lastName', '1 = 1'],
        ['tax_rates', 'name', '1 = 1'],
        ['line_tax', 'name_snapshot', 'snapshotted_at IS NULL'],
        ['invoice_tax', 'name_snapshot', 'snapshotted_at IS NULL'],
        ['accounting_ledger_entries', 'counterparty_name', 'counterparty_id IS NOT NULL AND entry_hash IS NULL AND locked_at IS NULL'],
    ];

    public function getDescription(): string
    {
        return 'Names stored as HTML, back to what was typed';
    }

    public function up(Schema $schema): void
    {
        // Data only, see postUp().
    }

    public function down(Schema $schema): void
    {
        // Nothing to undo: these are the names as they were typed.
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        foreach (self::NAMES as [$table, $column, $rows]) {
            $names = $this->connection->fetchAllNumeric(sprintf("SELECT id, %s FROM %s WHERE %s LIKE '%%&%%;%%' AND %s", $column, $table, $column, $rows));

            foreach ($names as [$id, $name]) {
                $typed = html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if ($typed !== $name) {
                    $this->connection->update($table, [$column => $typed], ['id' => $id]);
                }
            }
        }
    }
}
