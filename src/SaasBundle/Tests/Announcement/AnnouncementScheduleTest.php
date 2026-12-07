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

namespace Augias\SaasBundle\Tests\Announcement;

use Augias\SaasBundle\Announcement\AnnouncementKind;
use Augias\SaasBundle\Announcement\AnnouncementOutcome;
use Augias\SaasBundle\Announcement\AnnouncementSchedule;
use Augias\SaasBundle\Entity\ServiceAnnouncement;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Uid\Ulid;
use function dirname;

#[CoversClass(AnnouncementSchedule::class)]
#[CoversClass(ServiceAnnouncement::class)]
final class AnnouncementScheduleTest extends TestCase
{
    public function testAWindowWithinADayIsSaidInParisTime(): void
    {
        self::assertSame(
            'mardi 8 décembre 2026, de 22:00 à 22:30 (heure de Paris)',
            $this->describe('2026-12-08 21:00', '2026-12-08 21:30'),
        );
    }

    public function testAWindowOverMidnightNamesBothDays(): void
    {
        // The same day in UTC, two days in Paris.
        self::assertSame(
            'du mardi 8 décembre 2026 à 23:30 au mercredi 9 décembre 2026 à 00:30 (heure de Paris)',
            $this->describe('2026-12-08 22:30', '2026-12-08 23:30'),
        );
    }

    public function testAnIncidentOnlyHasAStart(): void
    {
        self::assertSame('depuis le mercredi 8 juillet 2026 à 14:05 (heure de Paris)', $this->describe('2026-07-08 12:05', null));
    }

    public function testTheFirstOfTheMonthIsWrittenTheFrenchWay(): void
    {
        self::assertSame('vendredi 1er janvier 2027, de 22:00 à 23:00 (heure de Paris)', $this->describe('2027-01-01 21:00', '2027-01-01 22:00'));
    }

    public function testWhatClosingMeansDependsOnWhen(): void
    {
        $maintenance = $this->announcement('2026-12-08 21:00', '2026-12-08 21:30');

        self::assertSame(AnnouncementOutcome::Cancelled, $maintenance->outcomeAt($this->utc('2026-12-08 20:59')));
        self::assertSame(AnnouncementOutcome::Finished, $maintenance->outcomeAt($this->utc('2026-12-08 21:10')));
        self::assertSame(AnnouncementOutcome::Resolved, $this->announcement('2026-12-08 21:00', null)->outcomeAt($this->utc('2026-12-08 22:00')));
    }

    private function describe(string $start, ?string $end): string
    {
        $translator = new Translator('fr');
        $translator->addLoader('yml', new YamlFileLoader());
        $translator->addResource('yml', dirname(__DIR__, 4) . '/translations/email.fr.yml', 'fr', 'email');

        return new AnnouncementSchedule($translator)->describe($this->announcement($start, $end));
    }

    private function announcement(string $start, ?string $end): ServiceAnnouncement
    {
        return new ServiceAnnouncement(
            new Ulid(),
            $end === null ? AnnouncementKind::Incident : AnnouncementKind::Maintenance,
            'Titre',
            'Texte',
            $this->utc($start),
            $end === null ? null : $this->utc($end),
            $this->utc($start),
            false,
            'op@example.test',
            $this->utc($start),
        );
    }

    private function utc(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}
