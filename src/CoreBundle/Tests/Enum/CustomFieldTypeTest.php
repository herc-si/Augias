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

namespace Augias\CoreBundle\Tests\Enum;

use Augias\CoreBundle\Enum\CustomFieldType;
use PHPUnit\Framework\TestCase;
use function array_column;

final class CustomFieldTypeTest extends TestCase
{
    public function testCases(): void
    {
        self::assertCount(9, CustomFieldType::cases());
        self::assertContains('text', array_column(CustomFieldType::cases(), 'value'));
        self::assertContains('multi_select', array_column(CustomFieldType::cases(), 'value'));
    }

    public function testRequiresOptions(): void
    {
        self::assertTrue(CustomFieldType::SELECT->requiresOptions());
        self::assertTrue(CustomFieldType::MULTI_SELECT->requiresOptions());
        self::assertFalse(CustomFieldType::TEXT->requiresOptions());
        self::assertFalse(CustomFieldType::NUMBER->requiresOptions());
    }

    public function testLabel(): void
    {
        self::assertSame('custom_field.type.text', CustomFieldType::TEXT->label());
        self::assertSame('custom_field.type.multi_select', CustomFieldType::MULTI_SELECT->label());
    }
}
