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
use Augias\SettingsBundle\Entity\Setting;
use Augias\SettingsBundle\SystemConfig;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version40000_99;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('functional')]
final class VatExemptGroundMigrationTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    /** An older company gets the very setting a new one is created with, once. */
    public function testACompanyAlreadyHereStaysInFranchise(): void
    {
        $manager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        $read = fn (): array => $manager->createQueryBuilder()->select('s')->from(Setting::class, 's')
            ->where('s.key = :key')->andWhere('s.company = :company')
            ->setParameter('key', SystemConfig::VAT_EXEMPT_GROUND_CONFIG_PATH)
            ->setParameter('company', $this->company->getId(), 'ulid')
            ->getQuery()->getResult();
        $migration = new Version40000_99($manager->getConnection(), new NullLogger());

        [$new] = $read();
        self::assertInstanceOf(Setting::class, $new);
        $migration->postDown(new Schema());
        $manager->clear();
        self::assertSame([], $read());

        $migration->postUp(new Schema());
        $migration->postUp(new Schema());
        $settings = $read();

        self::assertCount(1, $settings);
        self::assertInstanceOf(Setting::class, $settings[0]);
        self::assertSame('franchise', $settings[0]->getValue());
        self::assertSame([$new->getType(), $new->getDescription(), $new->getFormOptions()], [$settings[0]->getType(), $settings[0]->getDescription(), $settings[0]->getFormOptions()]);
    }
}
