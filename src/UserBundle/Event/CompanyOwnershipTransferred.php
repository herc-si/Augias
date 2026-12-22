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

namespace Augias\UserBundle\Event;

use Augias\CoreBundle\Entity\Company;
use Augias\UserBundle\Entity\User;

/**
 * A company has a new owner; the former one stayed on as an administrator.
 */
final readonly class CompanyOwnershipTransferred
{
    public function __construct(
        public Company $company,
        public User $owner,
    ) {
    }
}
