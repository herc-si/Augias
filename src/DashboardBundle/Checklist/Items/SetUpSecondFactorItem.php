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

namespace Augias\DashboardBundle\Checklist\Items;

use Augias\DashboardBundle\Checklist\ChecklistItemInterface;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Security\EmailCodePolicy;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The second factor is not required: whoever left it for later in the setup
 * journey finds it here (Rémi, 07/12/2026). The only item about the person
 * rather than their company.
 */
final readonly class SetUpSecondFactorItem implements ChecklistItemInterface
{
    public function __construct(
        private Security $security,
        private EmailCodePolicy $emailCodePolicy,
    ) {
    }

    public function getName(): string
    {
        return 'dashboard.checklist.set_up_second_factor.name';
    }

    public function getDescription(): string
    {
        return 'dashboard.checklist.set_up_second_factor.description';
    }

    public function getIcon(): string
    {
        return 'tabler:shield-lock';
    }

    public function getRoute(): string
    {
        return '_2fa_list';
    }

    public function getPriority(): int
    {
        return -150;
    }

    public function active(): bool
    {
        return true;
    }

    public function isComplete(): bool
    {
        $user = $this->security->getUser();

        if (! $user instanceof User) {
            return false;
        }

        return $user->isTotpAuthenticationEnabled()
            || ($this->emailCodePolicy->isAccepted() && $user->isEmailAuthEnabled());
    }
}
