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

namespace Augias\ElectronicInvoicingBundle\Manager;

use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use LogicException;

interface ElectronicInvoiceManagerInterface
{
    /**
     * Electronic invoicing only applies to French B2B clients with a SIRET —
     * not every client — so this must be true before showing the manual send
     * button or triggering the automatic send on publish.
     */
    public function isEligible(Invoice | CreditNote $invoice): bool;

    /**
     * Returns the submission the platform already accepted, without sending
     * again, when there is one: a document is deposited once. One the
     * platform rejected since does not count: the document is sent again.
     *
     * @throws LogicException if no active provider is configured, or it is unknown
     */
    public function send(Invoice | CreditNote $invoice): ElectronicInvoiceSubmission;

    /**
     * Whether the platform has this document, and did not reject it since.
     */
    public function wasAccepted(Invoice | CreditNote $document): bool;

    /**
     * Whether the client refused it (fr:210): it stays issued, and only a
     * credit note cancels it.
     */
    public function wasRefused(Invoice | CreditNote $document): bool;
}
