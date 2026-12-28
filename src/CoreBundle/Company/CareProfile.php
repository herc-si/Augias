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

use SolidWorx\Toggler\ToggleInterface;

/**
 * Whether the settings made for a health professional are offered: income and
 * expenses first, and VAT exempt as care.
 *
 * Not on the service. Who paid for care, and even the number a practice gives
 * a patient, can be health data, and hosting that for someone else takes a
 * certification (HDS, Code de la santé publique, art. L. 1111-8). Someone who
 * runs Augias on their own machine hosts nothing for anybody.
 *
 * @see \Augias\SaasBundle\Tests\Functional\CareProfileNotOfferedTest
 */
final readonly class CareProfile
{
    public function __construct(
        private ToggleInterface $toggle,
    ) {
    }

    public function isOffered(): bool
    {
        return ! $this->toggle->isActive('saas_enabled');
    }
}
