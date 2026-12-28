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

use Augias\PaymentBundle\Entity\Payment;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * What the payment provider kept on a payment.
 */
final class Version40000_98 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fee kept by the payment provider';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable(Payment::TABLE_NAME)->addColumn('fee', Types::INTEGER, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(Payment::TABLE_NAME)->dropColumn('fee');
    }
}
