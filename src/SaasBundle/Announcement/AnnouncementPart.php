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
 * The two messages an announcement may send.
 */
enum AnnouncementPart: string
{
    case Opening = 'opening';
    case Closing = 'closing';
}
