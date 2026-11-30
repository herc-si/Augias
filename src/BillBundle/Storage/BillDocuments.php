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

namespace Augias\BillBundle\Storage;

use Augias\BillBundle\Entity\Bill;
use Augias\CoreBundle\Storage\CompanyFileLocations;
use Augias\CoreBundle\Storage\DocumentStorage;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Ulid;
use function realpath;
use function str_starts_with;

/**
 * Finds the supplier's file attached to a bill.
 *
 * An imported file is kept with the other supporting documents, on the
 * attachments volume ({@see DocumentStorage}). Until 30/11/2026 it was written
 * under `var/bills/` inside the application's own directory: lost at every
 * redeploy of a container image, and out of sight of the web container when
 * the worker imported it. Those paths are still read, from where they were.
 *
 * @see \Augias\BillBundle\Tests\Storage\BillDocumentsTest
 */
final readonly class BillDocuments implements CompanyFileLocations
{
    public const string LEGACY_DIRECTORY = 'var/bills';

    public function __construct(
        private DocumentStorage $storage,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
    ) {
    }

    /**
     * The absolute path of the bill's file, or null when it has none or the
     * file is not on disk.
     */
    public function path(Bill $bill): ?string
    {
        $stored = $bill->getDocumentPath();

        if (null === $stored) {
            return null;
        }

        if (! str_starts_with($stored, self::LEGACY_DIRECTORY . '/')) {
            try {
                return $this->storage->path($stored);
            } catch (RuntimeException) {
                return null;
            }
        }

        // The legacy path is resolved and must land inside its directory.
        $root = realpath($this->projectDir . '/' . self::LEGACY_DIRECTORY);
        $resolved = realpath($this->projectDir . '/' . $stored);

        if (false === $root || false === $resolved || ! str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $resolved;
    }

    public function companyDirectories(Ulid $companyId): array
    {
        return [$this->projectDir . '/' . self::LEGACY_DIRECTORY . '/' . $companyId->toBase58()];
    }
}
