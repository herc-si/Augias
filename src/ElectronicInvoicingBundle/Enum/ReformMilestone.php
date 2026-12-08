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

namespace Augias\ElectronicInvoicingBundle\Enum;

use DateTimeImmutable;

/**
 * The dates the French e-invoicing reform sets, and what each one requires.
 * The default is the law's as of December 2026; one that moves is changed
 * for the whole deployment, see {@see \Augias\ElectronicInvoicingBundle\Reform\ReformCalendar}.
 */
enum ReformMilestone: string
{
    /** Every company must be able to receive electronic invoices. */
    case Receive = 'receive';

    /** Large and mid-sized companies issue them, and report. */
    case IssueLarge = 'issue_large';

    /** Small and micro companies issue them. */
    case IssueSmall = 'issue_small';

    /** Small and micro companies report their sales to private individuals. */
    case ReportSmall = 'report_small';

    public function defaultDate(): DateTimeImmutable
    {
        return new DateTimeImmutable(match ($this) {
            self::Receive, self::IssueLarge => '2026-09-01',
            self::IssueSmall, self::ReportSmall => '2027-09-01',
        });
    }
}
