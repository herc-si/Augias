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

namespace Augias\SaasBundle\Gift;

/**
 * Why time was offered. The customer sees it beside the time on their
 * subscription page, so each one reads as something said to them; the
 * operator's own words go in the comment, which they do not see.
 */
enum GiftReason: string
{
    case Promotion = 'promotion';
    case Loyalty = 'loyalty';
    case ServiceFailure = 'service_failure';
    case CommercialGesture = 'commercial_gesture';
    case Other = 'other';

    public function label(): string
    {
        return 'saas.gift.reason.' . $this->value;
    }
}
