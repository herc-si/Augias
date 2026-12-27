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

namespace Augias\SaasBundle\CustomPlan;

use Augias\CoreBundle\Entity\Company;
use DateTimeImmutable;

/**
 * What a plan made to measure changes for a company: what it pays now, what it
 * will pay, from when, and for how many companies.
 */
final readonly class CustomPlanChange
{
    /**
     * @param int $previousPrice cents a month
     * @param int $price         cents a month
     * @param int $used          companies its subscription covers now, its own included unless it is only there to pay
     */
    public function __construct(
        public Company $company,
        public string $previousPlan,
        public int $previousPrice,
        public int $previousCompanies,
        public int $price,
        public int $companies,
        public int $used,
        public DateTimeImmutable $chargedFrom,
    ) {
    }
}
