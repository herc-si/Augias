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

namespace Augias\CoreBundle\Tests\Migration;

use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version40000_91;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The former default gives way to the new one; words of the company's own stay.
 */
#[Group('functional')]
final class CreditNoteTextMigrationTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    private const string KEY = 'credit_note/default_terms';

    #[TestWith(['Montant à déduire de vos prochaines factures.', 'Montant déduit de la facture concernée si elle reste à payer ; sinon, remboursé ou déduit de vos prochaines factures.'])]
    #[TestWith(['Avoir valable un an.', 'Avoir valable un an.'])]
    public function testOnlyTheFormerDefaultIsReplaced(string $before, string $after): void
    {
        $connection = self::getContainer()->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        self::assertGreaterThan(0, $connection->update('app_config', ['setting_value' => $before], ['setting_key' => self::KEY]) ?: (int) $connection->fetchOne('SELECT COUNT(*) FROM app_config WHERE setting_key = ? AND setting_value = ?', [self::KEY, $before]));

        new Version40000_91($connection, new NullLogger())->postUp(new Schema());

        self::assertSame([$after], array_values(array_unique($connection->fetchFirstColumn('SELECT setting_value FROM app_config WHERE setting_key = ?', [self::KEY]))));
    }
}
