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

namespace Augias\SaasBundle\Onboarding\Step;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 40)]
final class UpgradeOfferStep extends AbstractOnboardingEmailStep
{
    public static function key(): string
    {
        return 'upgrade_offer';
    }

    public static function priority(): int
    {
        return 40;
    }

}
