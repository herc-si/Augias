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

namespace Augias\InvoiceBundle\Twig\Extension;

use Augias\InvoiceBundle\Entity\RecurringOptions;
use Augias\InvoiceBundle\Recurring\RecurringSchedule;
use DateTimeInterface;
use IntlDateFormatter;
use Override;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class RecurringOptionsExtension extends AbstractExtension
{
    public function __construct(
        private readonly RecurringSchedule $schedule,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return TwigFunction[]
     */
    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('recurring_frequency', $this->getRecurringFrequency(...)),
            new TwigFunction('recurring_occurrences', $this->schedule->getNextOccurrences(...)),
            new TwigFunction('recurring_end_date', $this->schedule->getEndDate(...)),
        ];
    }

    public function getRecurringFrequency(RecurringOptions $recurringOptions, bool $includeStartEndDates = true): string
    {
        $frequency = $this->schedule->getFrequency($recurringOptions);

        if ($frequency === '' || $frequency === '0') {
            return '';
        }

        if (! $includeStartEndDates || ! $recurringOptions->hasEndType()) {
            return $frequency;
        }

        $start = $recurringOptions->getRecurringInvoice()->getDateStart();

        if (! $start instanceof DateTimeInterface) {
            return $frequency;
        }

        $end = $this->schedule->getEndDate($recurringOptions);
        $parameters = ['%frequency%' => $frequency, '%start%' => $this->formatDate($start)];

        if (! $end instanceof DateTimeInterface) {
            return $this->translator->trans('invoice.recurring.every.from', $parameters);
        }

        $parameters['%end%'] = $this->formatDate($end);

        if ($recurringOptions->getEndType()->isAfter()) {
            return $this->translator->trans('invoice.recurring.every.from_to_count', $parameters + ['%count%' => $recurringOptions->getEndOccurrence() ?? 1]);
        }

        return $this->translator->trans('invoice.recurring.every.from_to', $parameters);
    }

    private function formatDate(DateTimeInterface $date): string
    {
        return (string) IntlDateFormatter::formatObject($date, [IntlDateFormatter::LONG, IntlDateFormatter::NONE], $this->translator->getLocale());
    }
}
