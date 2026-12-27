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

namespace Augias\CoreBundle\Tests\Functional;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\SettingsBundle\SystemConfig;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * The address of a new account is verified before it has a company: the
 * message was headed with the name of the first company of the instance
 * (trial of 27/12/2026).
 */
#[Group('functional')]
final class EmailOutsideACompanyTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testNoOtherCompanyIsNamed(): void
    {
        self::getContainer()->get(SystemConfig::class)->set('system/company/company_name', 'Somebody Else Ltd');
        $twig = self::getContainer()->get(Environment::class);

        self::assertStringContainsString('Somebody Else Ltd', $twig->render('@AugiasCore/Layout/Email/base.html.twig'));

        self::getContainer()->get(CompanySelector::class)->reset();

        $email = $twig->render('@AugiasCore/Layout/Email/base.html.twig');
        self::assertStringNotContainsString('Somebody Else Ltd', $email);
        self::assertStringContainsString('Augias', $email);
    }
}
