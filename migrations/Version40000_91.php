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

use Augias\ClientBundle\Entity\Client;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Two individuals may share a name, so the database no longer refuses it; the
 * rule that keeps two businesses apart is on {@see Client}.
 *
 * And the default text of credit notes: it sent the client to their next
 * invoices even when the credit note cancelled one still unpaid, a sum they
 * could then deduct twice. A text the company wrote itself is left alone, and
 * so are the credit notes already made.
 */
final class Version40000_91 extends AbstractMigration
{
    private const string KEY = 'credit_note/default_terms';

    /**
     * The former text, then the new one.
     */
    private const array TEXTS = [
        'Montant à déduire de vos prochaines factures.' => 'Montant déduit de la facture concernée si elle reste à payer ; sinon, remboursé ou déduit de vos prochaines factures.',
        'Amount to be deducted from your next invoices.' => 'Amount deducted from the invoice concerned if it is still unpaid; otherwise refunded or deducted from your next invoices.',
    ];

    public function getDescription(): string
    {
        return 'Let two individuals share a name; clearer default text for credit notes';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable(Client::TABLE_NAME);

        foreach ($table->getIndexes() as $index) {
            if ($index->isUnique() && ! $index->isPrimary() && ['name', 'company_id'] === $index->getColumns()) {
                $table->dropIndex($index->getName());
            }
        }
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(Client::TABLE_NAME)->addUniqueIndex(['name', 'company_id']);
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        foreach (self::TEXTS as $former => $new) {
            $this->replace($former, $new);
        }
    }

    /**
     * @throws Exception
     */
    public function postDown(Schema $schema): void
    {
        foreach (self::TEXTS as $former => $new) {
            $this->replace($new, $former);
        }
    }

    /**
     * @throws Exception
     */
    private function replace(string $from, string $to): void
    {
        foreach (['setting_value', 'default_value'] as $column) {
            $this->connection->update('app_config', [$column => $to], ['setting_key' => self::KEY, $column => $from]);
        }
    }
}
