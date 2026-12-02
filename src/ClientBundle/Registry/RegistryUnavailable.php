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

namespace Augias\ClientBundle\Registry;

use RuntimeException;

/**
 * The company register did not answer: thrown inside the cache callback, so
 * that nothing is kept, and caught by CompanyRegistry itself.
 *
 * @internal
 */
final class RegistryUnavailable extends RuntimeException
{
}
