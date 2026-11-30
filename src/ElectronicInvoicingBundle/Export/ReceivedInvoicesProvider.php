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

namespace Augias\ElectronicInvoicingBundle\Export;

use Augias\CoreBundle\Export\Attachment\ExportAttachment;
use Augias\CoreBundle\Export\Attachment\ExportAttachmentProvider;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceReceiptManagerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Generator;
use function file_get_contents;
use function pathinfo;
use function preg_replace;

/**
 * The invoices the company received through its platform, as the supplier
 * sent them, for its export: purchase invoices are kept as long as issued
 * ones, refused ones included.
 *
 * A file no longer on disk is fetched again from the platform when it still
 * can be — this is the archive a closing company leaves with.
 */
final readonly class ReceivedInvoicesProvider implements ExportAttachmentProvider
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ElectronicInvoiceReceiptManagerInterface $receipts,
    ) {
    }

    public function attachments(): Generator
    {
        foreach ($this->entityManager->getRepository(ElectronicInvoiceReceipt::class)->findAll() as $receipt) {
            if (! $receipt->hasDocument()) {
                continue;
            }

            $path = $this->receipts->documentFile($receipt);

            if (null === $path) {
                continue;
            }

            $name = $receipt->getInvoiceNumber() ?? $receipt->getExternalReference();

            yield new ExportAttachment(
                'received-invoices/' . $receipt->getId() . '-' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) . '.' . pathinfo($path, PATHINFO_EXTENSION),
                static fn (): string => (string) file_get_contents($path),
            );
        }
    }
}
