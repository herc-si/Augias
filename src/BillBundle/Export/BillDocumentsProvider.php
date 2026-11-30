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

namespace Augias\BillBundle\Export;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Storage\BillDocuments;
use Augias\CoreBundle\Export\Attachment\ExportAttachment;
use Augias\CoreBundle\Export\Attachment\ExportAttachmentProvider;
use Doctrine\ORM\EntityManagerInterface;
use Generator;
use function file_get_contents;
use function pathinfo;
use function preg_replace;

/**
 * The suppliers' files attached to bills — an imported Factur-X — for the
 * company's export: the vouchers behind its purchases, kept as long as its
 * own invoices.
 *
 * A bill made from an invoice received through the platform carries no file
 * of its own; that one comes with the received invoices.
 */
final readonly class BillDocumentsProvider implements ExportAttachmentProvider
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BillDocuments $documents,
    ) {
    }

    public function attachments(): Generator
    {
        foreach ($this->entityManager->getRepository(Bill::class)->findAll() as $bill) {
            $path = $this->documents->path($bill);

            if (null === $path) {
                continue;
            }

            $name = $bill->getBillNumber() ?? (string) $bill->getId();

            yield new ExportAttachment(
                'bills/' . $bill->getId() . '-' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) . '.' . pathinfo($path, PATHINFO_EXTENSION),
                static fn (): string => (string) file_get_contents($path),
            );
        }
    }
}
