<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\ElectronicInvoicingBundle\Reform;

use Augias\ElectronicInvoicingBundle\Enum\ReportedSales;
use DateTimeImmutable;

/**
 * What a company that sells to private individuals still has to do for its
 * sales to be reported, and the date by which the law requires it.
 */
final readonly class EReportingReminder
{
    public function __construct(
        public ReportedSales $sales,
        public DateTimeImmutable $requiredOn,
        /** The date is past: no longer a reminder but an alert. */
        public bool $overdue,
        /** Switched on, but no platform in use carries the reports. */
        public bool $needsPlatform,
    ) {
    }
}
