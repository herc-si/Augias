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

namespace Augias\DashboardBundle\Checklist;

use Augias\CoreBundle\Company\CurrentWorkflow;
use Augias\DashboardBundle\Checklist\DTO\ChecklistItemDTO;
use Augias\DashboardBundle\Checklist\DTO\ChecklistProgressDTO;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\UserSettingType;
use Augias\UserBundle\Repository\UserSettingRepository;
use Augias\UserBundle\Security\RouteAccess;

/**
 * Manages the onboarding checklist items and user progress.
 * @see \Augias\DashboardBundle\Tests\Checklist\ChecklistManagerTest
 */
final readonly class ChecklistManager
{
    /** Steps a company paid without invoicing does not start with. */
    private const array ABOUT_INVOICES = ['_clients_add', '_invoices_create', '_payment_settings_index'];

    /**
     * @param iterable<ChecklistItemInterface> $items
     */
    public function __construct(
        private iterable $items,
        private UserSettingRepository $userSettingRepository,
        private ?RouteAccess $routeAccess = null,
        private ?CurrentWorkflow $workflow = null,
    ) {
    }

    /**
     * Get all checklist items sorted by priority (highest first).
     *
     * @return array<ChecklistItemInterface>
     */
    public function getItems(): array
    {
        // A step whose screen the member's role does not open is not theirs to
        // take: "customise the settings" means nothing to an accountant.
        $items = array_filter(
            [...$this->items],
            fn (ChecklistItemInterface $item): bool => $item->active() && (! $this->routeAccess instanceof RouteAccess || $this->routeAccess->allows($item->getRoute())),
        );
        if ($this->workflow?->isIncomeAndExpenses() === true) {
            $items = array_filter($items, static fn (ChecklistItemInterface $item): bool => ! in_array($item->getRoute(), self::ABOUT_INVOICES, true));
        }

        usort($items, static fn (ChecklistItemInterface $a, ChecklistItemInterface $b): int => $b->getPriority() <=> $a->getPriority());

        return $items;
    }

    /**
     * Get checklist progress data for the current company.
     */
    public function getProgress(): ChecklistProgressDTO
    {
        $items = $this->getItems();
        $total = count($items);
        $completed = 0;

        $itemsData = [];
        foreach ($items as $item) {
            $isComplete = $item->isComplete();
            if ($isComplete) {
                ++$completed;
            }

            $itemsData[] = new ChecklistItemDTO(
                name: $item->getName(),
                description: $item->getDescription(),
                icon: $item->getIcon(),
                route: $item->getRoute(),
                completed: $isComplete,
            );
        }

        return new ChecklistProgressDTO(
            items: $itemsData,
            completed: $completed,
            total: $total,
            percentage: $total > 0 ? (int) round(($completed / $total) * 100) : 0,
            allComplete: $completed === $total && $total > 0,
        );
    }

    /**
     * Check if the user has dismissed the checklist.
     */
    public function isDismissed(User $user): bool
    {
        $setting = $this->userSettingRepository->getSetting($user, UserSettingType::OnboardingChecklistDismissed);

        return $setting?->getValue() === 'true';
    }

    /**
     * Dismiss the checklist for a user.
     */
    public function dismiss(User $user): void
    {
        $this->userSettingRepository->saveSetting(
            $user,
            UserSettingType::OnboardingChecklistDismissed,
            'true'
        );
    }

    /**
     * Check if the checklist should be shown to the user.
     * This is a pure read operation with no side effects.
     */
    public function shouldShow(User $user): bool
    {
        return ! $this->isDismissed($user);
    }
}
