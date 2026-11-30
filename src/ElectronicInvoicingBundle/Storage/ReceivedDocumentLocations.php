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

namespace Augias\ElectronicInvoicingBundle\Storage;

use Augias\CoreBundle\Storage\CompanyFileLocations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;

/**
 * Where the invoices a company received through its platform are kept: with
 * the supporting documents now, under the application's own directory before
 * 06/10/2026.
 *
 * @see \Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceReceiptManager
 */
final readonly class ReceivedDocumentLocations implements CompanyFileLocations
{
    public function __construct(
        #[Autowire(env: 'AUGIAS_ATTACHMENTS_DIR')]
        private string $attachmentsDir,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
    ) {
    }

    public function companyDirectories(Ulid $companyId): array
    {
        return [
            $this->attachmentsDir . '/einvoicing/incoming/' . $companyId->toBase58(),
            $this->projectDir . '/var/einvoicing/incoming/' . $companyId->toBase58(),
        ];
    }
}
