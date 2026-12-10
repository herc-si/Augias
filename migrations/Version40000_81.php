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

/**
 * A client created anywhere but the full form — the quick one on an invoice
 * or a quote, the import, the assistant — was saved with no currency, and
 * everything showed it in the company's own. The reports put its documents in
 * a table of their own, under no currency. Those clients take the company's
 * currency, which is the one their documents were issued in.
 */
final class Version40000_81 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Clients saved with no currency take their company\'s';
    }

    public function up(Schema $schema): void
    {
        // Data only — see postUp().
    }

    public function down(Schema $schema): void
    {
        // Not put back: no currency was never a state anything relied on.
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement(
            'UPDATE clients SET currency = (
                SELECT c.setting_value FROM app_config c
                WHERE c.company_id = clients.company_id AND c.setting_key = ? AND c.setting_value IS NOT NULL AND c.setting_value <> \'\'
            ) WHERE currency IS NULL',
            ['system/company/currency'],
        );
    }
}
