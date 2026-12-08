<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\ElectronicInvoicingBundle\Tests\Form\Type;

use Augias\ElectronicInvoicingBundle\Form\Type\EReportingSwitchType;
use Augias\SettingsBundle\Form\Extension\CheckBoxExtension;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;

#[CoversClass(EReportingSwitchType::class)]
#[AllowMockObjectsWithoutExpectations]
final class EReportingSwitchTypeTest extends TypeTestCase
{
    #[DataProvider('submissions')]
    public function testKeepsTheDayItWasSwitchedOn(?string $stored, ?string $submitted, ?string $expected): void
    {
        $form = $this->factory->create(EReportingSwitchType::class, null, ['data' => $stored]);
        self::assertSame(null !== $stored, $form->createView()->vars['checked']);

        $form->submit($submitted);

        self::assertSame($expected, $form->getData());
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string}>
     */
    public static function submissions(): iterable
    {
        yield 'switched on today' => [null, '1', '2026-12-08'];
        yield 'saved again, left on' => ['2026-10-01', '1', '2026-10-01'];
        yield 'switched off' => ['2026-10-01', null, null];
        yield 'left off' => [null, null, null];
    }

    protected function getExtensions(): array
    {
        return [new PreloadedExtension([new EReportingSwitchType(new MockClock('2026-12-08 10:00'))], [])];
    }

    /**
     * @return list<CheckBoxExtension>
     */
    protected function getTypeExtensions(): array
    {
        return [new CheckBoxExtension()];
    }
}
