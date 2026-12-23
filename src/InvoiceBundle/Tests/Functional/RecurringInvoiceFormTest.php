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

namespace Augias\InvoiceBundle\Tests\Functional;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\CronBundle\Enum\ScheduleEndType;
use Augias\CronBundle\Enum\ScheduleRecurringType;
use Augias\CronBundle\Form\Type\RecurringScheduleType;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\InvoiceBundle\Entity\RecurringInvoiceLine;
use Augias\InvoiceBundle\Entity\RecurringOptions;
use Augias\InvoiceBundle\Form\Type\RecurringInvoiceType;
use Augias\InvoiceBundle\Manager\InvoiceManager;
use Augias\InvoiceBundle\Twig\Extension\RecurringOptionsExtension;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What is chosen on the page of a recurring invoice is what the schedule does,
 * and what the page then says of it.
 */
#[CoversClass(RecurringScheduleType::class)]
#[CoversClass(RecurringOptionsExtension::class)]
#[Group('functional')]
final class RecurringInvoiceFormTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DoctrineTestTrait;

    public function testTheDayTickedIsTheDayOfTheSchedule(): void
    {
        $options = $this->options(ScheduleRecurringType::WEEKLY, [1], ScheduleEndType::NEVER);
        $days = self::getContainer()->get(FormFactoryInterface::class)->create(RecurringScheduleType::class, $options, ['csrf_protection' => false])->createView()['days'];

        $labels = [];

        foreach ($days as $day) {
            if ($day->vars['checked']) {
                $labels[] = $day->vars['label'];
            }
        }

        self::assertSame(['invoice.recurring.days.monday'], $labels);
    }

    public function testEditingKeepsTheStartDate(): void
    {
        $invoice = new RecurringInvoice();
        $invoice->setClient(ClientFactory::createOne(['company' => $this->company]));
        $invoice->setDateStart(CarbonImmutable::parse('2024-03-15'));

        $form = self::getContainer()->get(FormFactoryInterface::class)->create(RecurringInvoiceType::class, $invoice);

        self::assertSame('2024-03-15', $form->get('date_start')->getData()?->format('Y-m-d'));
    }

    /**
     * @param list<int> $days
     */
    #[DataProvider('provideFrequencies')]
    public function testTheScheduleIsToldInTheLanguageOfTheReader(string $locale, ScheduleRecurringType $type, array $days, ScheduleEndType $endType, string $expected): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale($locale);

        self::assertSame($expected, self::getContainer()->get(RecurringOptionsExtension::class)->getRecurringFrequency($this->options($type, $days, $endType)));
    }

    /**
     * @return iterable<array{string, ScheduleRecurringType, list<int>, ScheduleEndType, string}>
     */
    public static function provideFrequencies(): iterable
    {
        yield ['fr', ScheduleRecurringType::DAILY, [], ScheduleEndType::NEVER, 'Chaque jour, à partir du 23 décembre 2026'];
        yield ['fr', ScheduleRecurringType::WEEKLY, [1, 4], ScheduleEndType::ON, 'Chaque lundi et jeudi, du 23 décembre 2026 au 30 juin 2027'];
        yield ['fr', ScheduleRecurringType::MONTHLY, [1, 10, 20], ScheduleEndType::AFTER, 'Le 1er, 10 et 20 de chaque mois, du 23 décembre 2026 au 20 janvier 2027 (3 factures)'];
        yield ['fr', ScheduleRecurringType::YEARLY, [1, 7], ScheduleEndType::NEVER, 'Chaque année, le 23 janvier et 23 juillet, à partir du 23 décembre 2026'];
        yield ['en', ScheduleRecurringType::WEEKLY, [0], ScheduleEndType::NEVER, 'Every Sunday, from December 23, 2026'];
    }

    public function testTheDateOnTheLinesIsWrittenInTheLanguageOfTheInstance(): void
    {
        self::mockTime('2026-12-23 09:00:00');
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale('fr');

        $recurring = new RecurringInvoice();
        $recurring->setCompany($this->company);
        $recurring->setClient(ClientFactory::createOne(['company' => $this->company]));
        $recurring->addLine(new RecurringInvoiceLine()->setDescription('Forfait {month} {year}, {day_name} {day}')->setPrice(5000)->setQty(1)->setTotal(5000));

        $line = self::getContainer()->get(InvoiceManager::class)->createFromRecurring($recurring)->getLines()->first();

        self::assertInstanceOf(Line::class, $line);
        self::assertSame('Forfait décembre 2026, mercredi 23', $line->getDescription());
    }

    /**
     * @param list<int> $days
     */
    private function options(ScheduleRecurringType $type, array $days, ScheduleEndType $endType): RecurringOptions
    {
        $invoice = new RecurringInvoice();
        $invoice->setDateStart(CarbonImmutable::parse('2026-12-23'));

        $options = new RecurringOptions();
        $options->setRecurringInvoice($invoice);
        $options->setType($type)->setDays($days)->setEndType($endType);

        if ($endType->isOn()) {
            $options->setEndDate(CarbonImmutable::parse('2027-06-30'));
        }

        return $options->setEndOccurrence($endType->isAfter() ? 3 : null);
    }
}
