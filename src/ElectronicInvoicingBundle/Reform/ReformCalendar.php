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

namespace Augias\ElectronicInvoicingBundle\Reform;

use Augias\ElectronicInvoicingBundle\Entity\ReformDate;
use Augias\ElectronicInvoicingBundle\Enum\ReformMilestone;
use Augias\ElectronicInvoicingBundle\Repository\ReformDateRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * When the reform requires what: the law's dates, or the ones set since for
 * the whole deployment — the legislator has moved them before. HERC SI
 * changes them from its console; a self-hosted install follows the releases.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Reform\ReformCalendarTest
 */
final class ReformCalendar implements ResetInterface
{
    /** @var array<string, ReformDate>|null */
    private ?array $moved = null;

    public function __construct(
        private readonly ReformDateRepository $dates,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function date(ReformMilestone $milestone): DateTimeImmutable
    {
        return $this->change($milestone)?->getRequiredOn() ?? $milestone->defaultDate();
    }

    public function isReached(ReformMilestone $milestone): bool
    {
        return $this->clock->now()->format('Y-m-d') >= $this->date($milestone)->format('Y-m-d');
    }

    /** Who moved a date and when, null for one still at its default. */
    public function change(ReformMilestone $milestone): ?ReformDate
    {
        return $this->moved()[$milestone->value] ?? null;
    }

    /**
     * Back to its default, the date follows the releases again.
     */
    public function move(ReformMilestone $milestone, DateTimeImmutable $date, string $by): void
    {
        if ($date->format('Y-m-d') === $this->date($milestone)->format('Y-m-d')) {
            return;
        }

        $moved = $this->change($milestone);

        if ($date->format('Y-m-d') === $milestone->defaultDate()->format('Y-m-d')) {
            if ($moved instanceof ReformDate) {
                $this->entityManager->remove($moved);
            }
        } elseif ($moved instanceof ReformDate) {
            $moved->move($date, $by, DateTimeImmutable::createFromInterface($this->clock->now()));
        } else {
            $this->entityManager->persist(new ReformDate($milestone, $date, $by, DateTimeImmutable::createFromInterface($this->clock->now())));
        }

        $this->entityManager->flush();
        $this->reset();
    }

    public function reset(): void
    {
        $this->moved = null;
    }

    /**
     * @return array<string, ReformDate>
     */
    private function moved(): array
    {
        if (null === $this->moved) {
            $this->moved = [];

            foreach ($this->dates->findAll() as $date) {
                $this->moved[$date->getMilestone()->value] = $date;
            }
        }

        return $this->moved;
    }
}
