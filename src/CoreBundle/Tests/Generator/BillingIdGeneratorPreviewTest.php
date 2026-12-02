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

namespace Augias\CoreBundle\Tests\Generator;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Generator\BillingIdGenerator;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The example shown on the settings page: the number the next document of the
 * series will take with the values being typed, against the real database.
 */
#[CoversClass(BillingIdGenerator::class)]
final class BillingIdGeneratorPreviewTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testAnEmptySeriesShowsTheFirstNumberWithTheYearResolved(): void
    {
        $generator = self::getContainer()->get(BillingIdGenerator::class);
        $year = new DateTimeImmutable()->format('Y');

        self::assertSame(
            ['reset_needs_year' => false, 'next' => 'FACT-' . $year . '-0143', 'last' => null],
            $generator->preview('invoice', 'auto_increment', 'FACT-{year}-', '', '143', '4'),
        );
    }

    public function testABegunSeriesShowsTheNumberAfterTheLastOne(): void
    {
        InvoiceFactory::createOne(['client' => ClientFactory::new([]), 'invoiceId' => 'FACT-0143-2026']);

        $generator = self::getContainer()->get(BillingIdGenerator::class);

        self::assertSame(
            ['reset_needs_year' => false, 'next' => 'FACT-0144-2026', 'last' => '143'],
            $generator->preview('invoice', 'auto_increment', 'FACT-', '-2026', '1', '4'),
        );
    }

    public function testAYearlyResetWithoutTheYearIsFlagged(): void
    {
        $preview = self::getContainer()->get(BillingIdGenerator::class)
            ->preview('invoice', 'auto_increment', 'FACT-', '', '1', '4', '1');

        self::assertTrue($preview['reset_needs_year']);
    }
}
