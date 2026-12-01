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
use DateTimeImmutable;

/**
 * A company's closure date has come, its archive is there: the last call
 * before it is deleted. The archive was made when the closure was asked for,
 * and the company kept receiving meanwhile — electronic invoices, their
 * statuses. A listener that fetches what is still due and finds something
 * newer than the archive says so, and the archive is made again before
 * anything is deleted.
 */
final class CompanyClosureDue
{
    private bool $somethingNew = false;

    public function __construct(
        public readonly Company $company,
        public readonly DateTimeImmutable $archivedAt,
    ) {
    }

    public function somethingNew(): void
    {
        $this->somethingNew = true;
    }

    public function hasSomethingNew(): bool
    {
        return $this->somethingNew;
    }
}
