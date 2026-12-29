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

namespace Augias\ClientBundle\Action\Intervention;

use Augias\ClientBundle\Entity\Intervention;
use Symfony\Bridge\Twig\Attribute\Template;

final readonly class View
{
    /**
     * @return array{intervention: Intervention}
     */
    #[Template('@AugiasClient/Intervention/view.html.twig')]
    public function __invoke(Intervention $intervention): array
    {
        return ['intervention' => $intervention];
    }
}
