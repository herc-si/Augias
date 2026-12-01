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
 * A company is about to be deleted, with everything in it. Whatever lives
 * outside the database on its behalf — a subscription at the payment
 * provider — has to end now: nothing may be charged for a company that no
 * longer exists.
 */
final readonly class CompanyPurging
{
    public function __construct(
        public Company $company,
    ) {
    }
}
