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

namespace Augias\SaasBundle\Announcement;

use Augias\CoreBundle\Intl\LocalisedDate;
use Augias\CoreBundle\Twig\Extension\FrenchFirstOfMonthExtension;
use Augias\SaasBundle\Entity\ServiceAnnouncement;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * When an announcement is for, in words: "mardi 8 décembre 2026, de 22:00 à
 * 22:30 (heure de Paris)".
 *
 * Always in Paris time and said to be: the servers run in UTC, and a
 * maintenance announced an hour off is worse than none.
 *
 * @see \Augias\SaasBundle\Tests\Announcement\AnnouncementScheduleTest
 */
final readonly class AnnouncementSchedule
{
    public const string TIMEZONE = 'Europe/Paris';

    private LocalisedDate $dates;

    public function __construct(
        private TranslatorInterface $translator,
    ) {
        $this->dates = new LocalisedDate();
    }

    /**
     * Empty for an information, which happens at no particular time.
     */
    public function describe(ServiceAnnouncement $announcement): string
    {
        if ($announcement->getKind() === AnnouncementKind::Information) {
            return '';
        }

        $start = $this->local($announcement->getStartsAt());
        $end = $announcement->getEndsAt();

        if (! $end instanceof DateTimeImmutable) {
            return $this->translator->trans('saas.announcement.when.since', [
                '%date%' => $this->date($start),
                '%time%' => $this->time($start),
            ], 'email');
        }

        $end = $this->local($end);
        $sameDay = $start->format('Y-m-d') === $end->format('Y-m-d');

        return $this->translator->trans($sameDay ? 'saas.announcement.when.same_day' : 'saas.announcement.when.several_days', [
            '%date%' => $this->date($start),
            '%start%' => $this->time($start),
            '%end_date%' => $this->date($end),
            '%end%' => $this->time($end),
        ], 'email');
    }

    private function local(DateTimeImmutable $date): DateTimeImmutable
    {
        return $date->setTimezone(new DateTimeZone(self::TIMEZONE));
    }

    private function date(DateTimeImmutable $date): string
    {
        $locale = $this->translator->getLocale();

        return FrenchFirstOfMonthExtension::firstOfMonth($this->dates->format($date, 'full', 'none', $locale), $locale);
    }

    private function time(DateTimeImmutable $date): string
    {
        return $this->dates->format($date, 'none', 'short', $this->translator->getLocale());
    }
}
