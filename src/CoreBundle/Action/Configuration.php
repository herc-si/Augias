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

namespace Augias\CoreBundle\Action;

use Symfony\Bridge\Twig\Attribute\Template;

/**
 * Everything there is to set, on one page: the tabs of the settings and the
 * screens beside them. Read from the menu, which already leaves out what the
 * member's role does not open.
 */
final class Configuration
{
    /**
     * @return array{}
     */
    #[Template('@AugiasCore/Configuration/index.html.twig')]
    public function __invoke(): array
    {
        return [];
    }
}
