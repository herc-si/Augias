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

/**
 * What closing an announcement means, read from when it was closed.
 */
enum AnnouncementOutcome: string
{
    /** A maintenance called off before it began. */
    case Cancelled = 'cancelled';

    /** A maintenance closed once it had begun. */
    case Finished = 'finished';

    /** An incident that is over. */
    case Resolved = 'resolved';
}
