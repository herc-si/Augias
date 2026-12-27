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

use Augias\CoreBundle\Entity\Company;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * A company may be there only to pay for those its owner looks after.
 */
final class Version40000_94 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remember the companies that only pay for the ones their owner looks after';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable(Company::TABLE_NAME)->addColumn('clients_only', Types::BOOLEAN, ['default' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable(Company::TABLE_NAME)->dropColumn('clients_only');
    }
}
