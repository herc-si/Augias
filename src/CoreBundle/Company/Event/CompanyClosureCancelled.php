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

namespace Augias\CoreBundle\Company\Event;

use Augias\CoreBundle\Entity\Company;

/**
 * A closure is called off: what it stopped may start again.
 */
final readonly class CompanyClosureCancelled
{
    public function __construct(
        public Company $company,
    ) {
    }
}
