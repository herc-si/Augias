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

namespace Augias\CoreBundle\Company;

/**
 * The professional insurance a craftsman must print on each quote and each
 * invoice when it is compulsory, as the decennial insurance of the building
 * trades is: the insurance taken out, the insurer's or guarantor's details,
 * and the geographic coverage of the contract (loi n° 96-603 du 5 juillet
 * 1996, art. 22-2). The policy number is not asked for, but is customary.
 *
 * @see CompanyProfessionalInsurance
 */
final readonly class ProfessionalInsurance
{
    public function __construct(
        public string $insurer,
        public ?string $kind = null,
        public ?string $policyNumber = null,
        public ?string $coverage = null,
    ) {
    }
}
