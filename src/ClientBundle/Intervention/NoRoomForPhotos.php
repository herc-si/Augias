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

namespace Augias\ClientBundle\Intervention;

use RuntimeException;

/**
 * The plan has no room left for these photographs.
 */
final class NoRoomForPhotos extends RuntimeException
{
    public function __construct(
        public readonly PhotoUsage $usage,
    ) {
        parent::__construct('The plan has no room left for these photographs.');
    }
}
