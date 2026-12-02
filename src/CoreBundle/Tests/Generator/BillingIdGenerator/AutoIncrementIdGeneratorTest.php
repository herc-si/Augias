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

namespace Augias\CoreBundle\Tests\Generator\BillingIdGenerator;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Generator\BillingIdGenerator\AutoIncrementIdGenerator;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\QuoteBundle\Entity\Quote;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use function str_repeat;

#[CoversClass(AutoIncrementIdGenerator::class)]
final class AutoIncrementIdGeneratorTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testItGeneratesTheSameIdWhenNotSavingAnyEntities(): void
    {
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('1', $generator->generate(new Invoice(), ['field' => 'invoiceId']));
        self::assertSame('1', $generator->generate(new Invoice(), ['field' => 'invoiceId']));

        self::assertSame('1', $generator->generate(new Quote(), ['field' => 'quoteId']));
        self::assertSame('1', $generator->generate(new Quote(), ['field' => 'quoteId']));
    }

    public function testItIncrementsTheId(): void
    {
        $client = ClientFactory::new([]);

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => '1']);

        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('2', $generator->generate(new Invoice(), ['field' => 'invoiceId']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => '2']);

        self::assertSame('3', $generator->generate(new Invoice(), ['field' => 'invoiceId']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => '101']);

        self::assertSame('102', $generator->generate(new Invoice(), ['field' => 'invoiceId']));
        self::assertSame('1', $generator->generate(new Quote(), ['field' => 'quoteId']));
    }

    public function testItIncrementsTheIdWithPrefix(): void
    {
        $client = ClientFactory::new([]);

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'INV-1']);

        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('2', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'INV-', 'suffix' => '']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'INV-2']);

        self::assertSame('3', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'INV-', 'suffix' => '']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'INV-101']);

        self::assertSame('102', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'INV-', 'suffix' => '']));
    }

    public function testItIncrementsTheIdWithSuffix(): void
    {
        $client = ClientFactory::new([]);

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => '1-00']);

        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('2', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => '', 'suffix' => '-00']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => '2-00']);

        self::assertSame('3', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => '', 'suffix' => '-00']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => '101-00']);

        self::assertSame('102', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => '', 'suffix' => '-00']));
    }

    public function testItIncrementsTheIdWithPrefixAndSuffix(): void
    {
        $client = ClientFactory::new([]);

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'INV-1-00']);

        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('2', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'INV-', 'suffix' => '-00']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'INV-2-00']);

        self::assertSame('3', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'INV-', 'suffix' => '-00']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'INV-101-00']);

        self::assertSame('102', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'INV-', 'suffix' => '-00']));
    }

    /**
     * A number from before the prefix was set — shorter than it, or not a
     * number once it is cut off — says nothing about the next one. On
     * PostgreSQL it made creating a quote a 500: "negative substring length
     * not allowed", then "invalid input syntax for type numeric" (preprod,
     * 06/10/2026).
     */
    public function testANumberFromAnotherSchemeIsLeftOut(): void
    {
        $client = ClientFactory::new([]);

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => '7']);
        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACTURE-ABC']);
        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'DEV-2026-0004']);

        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('5', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'DEV-2026-', 'suffix' => '']));
    }

    public function testOnlyNumbersFromAnotherSchemeStartsAtOne(): void
    {
        InvoiceFactory::createOne(['client' => ClientFactory::new([]), 'invoiceId' => '7']);

        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('1', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'DEV-2026-', 'suffix' => '']));
    }

    /**
     * Carrying on the series of the software used before: the last invoice
     * there was 142, so the first one here is 143.
     */
    public function testAnEmptySeriesStartsAtTheFirstNumber(): void
    {
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('143', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'FACT-', 'suffix' => '', 'first_number' => '143']));
        self::assertSame('0143', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'FACT-', 'suffix' => '', 'first_number' => '143', 'digits' => '4']));
    }

    /**
     * Once a number is issued the next one follows it: a first number set
     * afterwards can neither take the series back under an issued number nor
     * leave a gap in it.
     */
    public function testTheFirstNumberIsIgnoredOnceTheSeriesHasBegun(): void
    {
        InvoiceFactory::createOne(['client' => ClientFactory::new([]), 'invoiceId' => 'FACT-0143']);

        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        foreach (['1', '100', '500'] as $first) {
            self::assertSame('0144', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'FACT-', 'suffix' => '', 'first_number' => $first, 'digits' => '4']));
        }
    }

    public function testNumbersArePaddedToTheDigitsAskedFor(): void
    {
        $client = ClientFactory::new([]);
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));
        $options = ['field' => 'invoiceId', 'prefix' => 'FACT-', 'suffix' => '-2026', 'digits' => '4'];

        self::assertSame('0001', $generator->generate(new Invoice(), $options));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACT-0009-2026']);

        self::assertSame('0010', $generator->generate(new Invoice(), $options));

        // Wider than the padding: never cut.
        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACT-12345-2026']);

        self::assertSame('12346', $generator->generate(new Invoice(), $options));
    }

    /**
     * Read from settings stored as text: a blank, zero, a negative number or a
     * typo falls back on the default rather than numbering a document 0.
     */
    public function testUnusableSettingsFallBackOnTheDefaults(): void
    {
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        foreach ([null, '', '0', '-3', 'abc', '1.5'] as $value) {
            self::assertSame('1', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'first_number' => $value, 'digits' => $value]));
        }

        self::assertSame(
            str_repeat('0', AutoIncrementIdGenerator::MAX_DIGITS - 1) . '1',
            $generator->generate(new Invoice(), ['field' => 'invoiceId', 'digits' => '40']),
        );
    }

    public function testTheLastNumberIsReadWithTheAffixes(): void
    {
        $client = ClientFactory::new([]);
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame(0, $generator->lastNumber(Invoice::class, 'invoiceId', 'FACT-', '-2026'));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACT-0142-2026']);

        self::assertSame(142, $generator->lastNumber(Invoice::class, 'invoiceId', 'FACT-', '-2026'));
    }

    /**
     * Only a number between this prefix and this suffix counts. Cut off by
     * length, DEV-0051-2026 read against `DEV-{year}-` gave 2026, and a quote
     * number of the same shape bumped the invoice series (02/12/2026).
     */
    public function testANumberWithOtherAffixesOfTheSameLengthIsLeftOut(): void
    {
        $client = ClientFactory::new([]);
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'DEV-0051-2026']);
        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACX-0900-2026']);

        self::assertSame(0, $generator->lastNumber(Invoice::class, 'invoiceId', 'DEV-{year}-', ''));
        self::assertSame(0, $generator->lastNumber(Invoice::class, 'invoiceId', 'FACT-', '-{year}'));
    }

    /**
     * `{year}` stands for any year: last year's invoices carry the series on,
     * whether the year is in the suffix or in the prefix.
     */
    public function testTheSeriesCarriesOnAcrossYears(): void
    {
        $client = ClientFactory::new([]);
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACT-0143-2025']);
        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACT-2025-0007']);

        self::assertSame('0144', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'FACT-', 'suffix' => '-{year}', 'digits' => '4']));
        self::assertSame('0008', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'FACT-{year}-', 'suffix' => '', 'digits' => '4']));
    }

    /**
     * Asked to start again every year: the first invoice of 2027 is 1 again,
     * and the year in the number keeps it apart from the 1 of 2026.
     */
    public function testAYearlyResetStartsEachYearAtOne(): void
    {
        $client = ClientFactory::new([]);
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));
        $options = ['field' => 'invoiceId', 'prefix' => 'FACT-', 'suffix' => '-{year}', 'digits' => '4', 'yearly_reset' => '1', 'first_number' => '500'];

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACT-0143-2026']);

        self::assertSame('0001', $generator->generate(new Invoice(), [...$options, 'year' => '2027']));
        self::assertSame('0144', $generator->generate(new Invoice(), [...$options, 'year' => '2026']));

        InvoiceFactory::createOne(['client' => $client, 'invoiceId' => 'FACT-0001-2027']);

        self::assertSame('0002', $generator->generate(new Invoice(), [...$options, 'year' => '2027']));
    }

    /**
     * The first number still starts a series that has nothing numbered yet,
     * yearly reset or not: carrying on from another software in June.
     */
    public function testAYearlyResetKeepsTheFirstNumberOfAnEmptySeries(): void
    {
        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('0143', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'FACT-{year}-', 'suffix' => '', 'digits' => '4', 'yearly_reset' => '1', 'first_number' => '143', 'year' => '2026']));
    }

    /**
     * Without the year in the number, starting again would issue FACT-0001
     * twice: the series carries on.
     */
    public function testAYearlyResetWithoutTheYearCarriesOn(): void
    {
        InvoiceFactory::createOne(['client' => ClientFactory::new([]), 'invoiceId' => 'FACT-0143']);

        $generator = new AutoIncrementIdGenerator(self::getContainer()->get('doctrine'));

        self::assertSame('0144', $generator->generate(new Invoice(), ['field' => 'invoiceId', 'prefix' => 'FACT-', 'suffix' => '', 'digits' => '4', 'yearly_reset' => '1', 'year' => '2027']));
        self::assertFalse(AutoIncrementIdGenerator::resetsYearly(['prefix' => 'FACT-', 'suffix' => '', 'yearly_reset' => '1']));
        self::assertTrue(AutoIncrementIdGenerator::resetsYearly(['prefix' => 'FACT-', 'suffix' => '-{year}', 'yearly_reset' => true]));
        self::assertFalse(AutoIncrementIdGenerator::resetsYearly(['prefix' => 'FACT-', 'suffix' => '-{year}', 'yearly_reset' => null]));
    }
}
