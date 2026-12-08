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

namespace Augias\ElectronicInvoicingBundle\Twig;

use Augias\ElectronicInvoicingBundle\Enum\ReformMilestone;
use Augias\ElectronicInvoicingBundle\Reform\EReportingReminder;
use Augias\ElectronicInvoicingBundle\Reform\EReportingReminders;
use Augias\ElectronicInvoicingBundle\Reform\PrivateSalesReporting;
use Augias\ElectronicInvoicingBundle\Reform\ReformCalendar;
use DateTimeImmutable;
use Twig\Attribute\AsTwigFunction;
use function usort;

/**
 * The reform's dates as the deployment holds them, and the company's own
 * standing on reporting its sales to private individuals.
 */
final readonly class ReformExtension
{
    public function __construct(
        private ReformCalendar $calendar,
        private PrivateSalesReporting $reporting,
        private EReportingReminders $reminders,
    ) {
    }

    #[AsTwigFunction('reform_date')]
    public function date(string $milestone): DateTimeImmutable
    {
        return $this->calendar->date(ReformMilestone::from($milestone));
    }

    #[AsTwigFunction('reform_reached')]
    public function reached(string $milestone): bool
    {
        return $this->calendar->isReached(ReformMilestone::from($milestone));
    }

    /**
     * @return list<array{key: string, date: DateTimeImmutable, reached: bool}> earliest first
     */
    #[AsTwigFunction('reform_calendar')]
    public function calendar(): array
    {
        $steps = [];

        foreach (ReformMilestone::cases() as $milestone) {
            $steps[] = ['key' => $milestone->value, 'date' => $this->calendar->date($milestone), 'reached' => $this->calendar->isReached($milestone)];
        }

        usort($steps, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return $steps;
    }

    #[AsTwigFunction('ereporting_since')]
    public function reportingSince(): ?DateTimeImmutable
    {
        return $this->reporting->switchedOnSince();
    }

    #[AsTwigFunction('ereporting_reminder')]
    public function reminder(): ?EReportingReminder
    {
        return $this->reminders->current();
    }
}
