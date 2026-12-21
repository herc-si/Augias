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
 * The status written across the document, on by default since SolidInvoice:
 * a client received an invoice marked « EN ATTENTE » (recette du 21/12/2026).
 * Off by default now, and off for the companies that never changed it.
 */
final class Version40000_85 extends AbstractMigration
{
    private const array KEYS = ['invoice/watermark', 'quote/watermark'];

    public function getDescription(): string
    {
        return 'Status watermark off by default on invoices and quotes';
    }

    public function up(Schema $schema): void
    {
        // Data only — see postUp().
    }

    public function down(Schema $schema): void
    {
        // Not put back: a company that wants it turns it on in its settings.
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        foreach (self::KEYS as $key) {
            $this->connection->executeStatement(
                'UPDATE app_config SET setting_value = ? WHERE setting_key = ? AND setting_value = ? AND default_value = ?',
                ['0', $key, '1', '1'],
            );
            $this->connection->executeStatement(
                'UPDATE app_config SET default_value = ? WHERE setting_key = ?',
                ['0', $key],
            );
        }
    }
}
