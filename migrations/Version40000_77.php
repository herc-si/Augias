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
use function in_array;
use function preg_match;
use function preg_replace;

/**
 * The number of a supplier created from an invoice was kept under "Tax ID",
 * a label no form knows: it takes the name of what it is.
 */
final class Version40000_77 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supplier numbers kept as "Tax ID" become a SIRET, a SIREN or a VAT number';
    }

    public function up(Schema $schema): void
    {
        // Data only, see postUp().
    }

    public function down(Schema $schema): void
    {
        // Nothing to undo: the numbers themselves do not change.
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        $numbers = $this->connection->fetchAllNumeric("SELECT id, client_id, value FROM tax_identifier WHERE label = 'Tax ID' AND client_id IS NOT NULL");

        foreach ($numbers as [$id, $client, $value]) {
            $label = $this->labelFor((string) $value);

            // One SIRET, one SIREN and one VAT number per record.
            if (in_array($label, $this->connection->fetchFirstColumn('SELECT label FROM tax_identifier WHERE client_id = ?', [$client]), true)) {
                $label = 'Autre';
            }

            $this->connection->update('tax_identifier', ['label' => $label], ['id' => $id]);
        }
    }

    private function labelFor(string $value): string
    {
        $value = (string) preg_replace('/[^0-9A-Za-z]+/', '', $value);

        return match (true) {
            1 === preg_match('/^\d{14}$/', $value) => 'SIRET',
            1 === preg_match('/^\d{9}$/', $value) => 'SIREN',
            1 === preg_match('/^[A-Za-z]{2}[0-9A-Za-z]{2,13}$/', $value) => 'TVA intracommunautaire',
            default => 'Autre',
        };
    }
}
