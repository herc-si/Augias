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

enum AnnouncementKind: string
{
    /** Planned: it has a start and an end, and is announced beforehand. */
    case Maintenance = 'maintenance';

    /** Under way: nobody knows when it ends, the operator says so when it does. */
    case Incident = 'incident';

    /**
     * Something customers must be told in writing, such as new terms or
     * prices: an e-mail, no banner, nothing to close.
     */
    case Information = 'information';
}
