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
 * The file is not a photograph that can be opened here.
 */
final class UnreadablePhoto extends RuntimeException
{
}
