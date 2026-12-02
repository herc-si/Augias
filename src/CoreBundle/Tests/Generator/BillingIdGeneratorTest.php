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
use Augias\CoreBundle\Generator\BillingIdGenerator\AutoIncrementIdGenerator;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\QuoteBundle\Entity\Quote;
use Augias\SettingsBundle\SystemConfig;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Each series read from its own settings, against the real database: the
 * number that follows is worked out from the documents already numbered.
 */
#[CoversClass(BillingIdGenerator::class)]
final class BillingIdGeneratorTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testAnEmptySeriesStartsAtOne(): void
    {
        self::assertSame('1', $this->generator([])->generate(new Invoice()));
    }

    public function testThePrefixAndSuffixFrameTheNumber(): void
    {
        $generator = $this->generator([
            'invoice/id_generation/id_prefix' => 'INV-',
            'invoice/id_generation/id_suffix' => '-00',
        ]);

        self::assertSame('INV-1-00', $generator->generate(new Invoice()));

        InvoiceFactory::createOne(['client' => ClientFactory::new([]), 'invoiceId' => 'INV-9-00']);

        self::assertSame('INV-10-00', $generator->generate(new Invoice()));
    }

    /**
     * The year is stored as `{year}` and printed as the current one, while
     * last year's documents still carry the series on.
     */
    public function testTheYearPlaceholderIsResolved(): void
    {
        $year = new DateTimeImmutable()->format('Y');

        InvoiceFactory::createOne(['client' => ClientFactory::new([]), 'invoiceId' => 'FACT-9-2025']);

        $generator = $this->generator([
            'invoice/id_generation/id_prefix' => 'FACT-',
            'invoice/id_generation/id_suffix' => '-{year}',
        ]);

        self::assertSame('FACT-10-' . $year, $generator->generate(new Invoice()));
    }

    /**
     * A credit note is numbered in a series of its own — reading the invoice
     * settings would interleave the two and break both runs.
     */
    public function testGenerateReadsTheCreditNoteSeries(): void
    {
        $year = new DateTimeImmutable()->format('Y');

        $generator = $this->generator([
            'invoice/id_generation/id_prefix' => 'FACT-',
            'credit_note/id_generation/id_prefix' => 'AV-',
            'credit_note/id_generation/id_suffix' => '-{year}',
        ]);

        self::assertSame('AV-1-' . $year, $generator->generate(new CreditNote()));
    }

    /**
     * Each series carries its own first number and width.
     */
    public function testTheFirstNumberAndDigitsOfTheSeriesAreRead(): void
    {
        $generator = $this->generator([
            'quote/id_generation/id_prefix' => 'DEV-',
            'quote/id_generation/first_number' => '143',
            'quote/id_generation/digits' => '4',
        ]);

        self::assertSame('DEV-0143', $generator->generate(new Quote()));
    }

    /**
     * Options given by the caller win over the settings.
     */
    public function testAnOptionGivenWinsOverTheSetting(): void
    {
        $generator = $this->generator(['invoice/id_generation/digits' => '4']);

        self::assertSame('01', $generator->generate(new Invoice(), ['digits' => '2']));
    }

    public function testAnUnknownDocumentIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->generator([])->generate(new \stdClass());
    }

    public function testThePreviewOfAnUnknownSeriesIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // @phpstan-ignore argument.type (the point is a series that does not exist)
        $this->generator([])->preview('bill', '', '', '1', '1');
    }

    /**
     * @param array<string, string> $settings
     */
    private function generator(array $settings): BillingIdGenerator
    {
        $config = $this->createStub(SystemConfig::class);
        $config->method('get')->willReturnCallback(static fn (string $key): ?string => $settings[$key] ?? null);

        return new BillingIdGenerator(
            new AutoIncrementIdGenerator(self::getContainer()->get('doctrine')),
            $config,
        );
    }
}
