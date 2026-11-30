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

namespace Augias\CoreBundle\Storage;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Ulid;

/**
 * Removes the files a deleted company leaves on disk: its supporting
 * documents, the invoices it received, the bills it imported.
 *
 * Called once the company's rows are gone, by whatever deleted it.
 *
 * @see \Augias\CoreBundle\Tests\Storage\CompanyFilesTest
 */
final readonly class CompanyFiles
{
    /**
     * @param iterable<CompanyFileLocations> $locations
     */
    public function __construct(
        #[AutowireIterator(CompanyFileLocations::TAG)]
        private iterable $locations,
        private Filesystem $filesystem,
    ) {
    }

    public function remove(Ulid $companyId): void
    {
        foreach ($this->locations as $location) {
            $this->filesystem->remove($location->companyDirectories($companyId));
        }
    }
}
