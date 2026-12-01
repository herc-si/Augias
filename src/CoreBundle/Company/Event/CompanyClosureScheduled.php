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

use Augias\CoreBundle\Company\ClosureReason;
use Augias\CoreBundle\Entity\Company;

/**
 * A company's closure date is set. On the hosted service, a closure the owner
 * asked for stops the subscription's renewals (SaasBundle).
 */
final readonly class CompanyClosureScheduled
{
    public function __construct(
        public Company $company,
        public ClosureReason $reason,
    ) {
    }
}
