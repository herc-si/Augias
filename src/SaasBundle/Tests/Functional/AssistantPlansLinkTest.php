<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\SaasBundle\Tests\Functional;

use Augias\McpBundle\Assistant\Assistant;
use Augias\McpBundle\Mcp\Tool\PlanLimits;
use Augias\Test\SaasKernel;
use Override;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * On the hosted service, the link to the plans the assistant gives exists.
 */
#[Group('saas-kernel')]
final class AssistantPlansLinkTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testThePlansHaveAnAddress(): void
    {
        self::bootKernel();

        $limits = self::getContainer()->get(PlanLimits::class);
        self::assertInstanceOf(PlanLimits::class, $limits);
        self::assertStringEndsWith('/subscription/plans', (string) $limits->plansUrl());
        self::assertInstanceOf(Assistant::class, self::getContainer()->get(Assistant::class));
    }
}
