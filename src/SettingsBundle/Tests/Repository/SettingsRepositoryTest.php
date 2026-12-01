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

namespace Augias\SettingsBundle\Tests\Repository;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\SettingsBundle\Repository\SettingsRepository;
use Augias\SettingsBundle\SystemConfig;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Reading a setting for a company leaves the company selected before as it
 * was: a command going through every company read the next ones scoped to
 * the first (app-test, 01/12/2026).
 */
#[CoversClass(SettingsRepository::class)]
final class SettingsRepositoryTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testReadingForAnotherCompanyKeepsTheSelectedOne(): void
    {
        $other = $this->otherCompany();

        self::getContainer()->get(SystemConfig::class)->get(SystemConfig::VAT_EXEMPT_CONFIG_PATH, $other);

        self::assertEquals($this->company->getId(), $this->selector()->getCompany());
        self::assertTrue($this->entityManager()->getFilters()->isEnabled('company'));
    }

    public function testReadingWithNoCompanySelectedLeavesNoneSelected(): void
    {
        $this->selector()->reset();

        self::getContainer()->get(SystemConfig::class)->get(SystemConfig::VAT_EXEMPT_CONFIG_PATH, $this->company);

        self::assertNull($this->selector()->getCompany());
        self::assertFalse($this->entityManager()->getFilters()->isEnabled('company'));
    }

    public function testTheSettingReadIsTheCompanysOwn(): void
    {
        $other = $this->otherCompany();
        $config = self::getContainer()->get(SystemConfig::class);
        $config->set(SystemConfig::VAT_EXEMPT_CONFIG_PATH, '1');

        self::assertTrue($config->isVatExempt($this->company));
        self::assertNotSame('1', $config->get(SystemConfig::VAT_EXEMPT_CONFIG_PATH, $other));
    }

    /**
     * Created, a company is selected: the test's own is selected again.
     */
    private function otherCompany(): Company
    {
        $other = CompanyFactory::createOne(['name' => 'Other']);
        $this->selector()->switchCompany($this->company->getId());

        return $other;
    }

    private function selector(): CompanySelector
    {
        return self::getContainer()->get(CompanySelector::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get('doctrine.orm.entity_manager');
    }
}
