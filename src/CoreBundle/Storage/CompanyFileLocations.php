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

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Uid\Ulid;

/**
 * Where a part of the application keeps files that belong to one company.
 *
 * Deleting a company removes its rows through the database's own cascades,
 * which no Doctrine listener sees: a file removed "when its row goes" is never
 * removed when the company goes. Every directory listed here is, by
 * {@see CompanyFiles}, once the company is deleted.
 */
#[AutoconfigureTag(self::TAG)]
interface CompanyFileLocations
{
    public const string TAG = 'augias.company_file_locations';

    /**
     * Absolute directories holding this company's files and nobody else's,
     * including where they were kept before; missing ones are fine.
     *
     * @return list<string>
     */
    public function companyDirectories(Ulid $companyId): array;
}
