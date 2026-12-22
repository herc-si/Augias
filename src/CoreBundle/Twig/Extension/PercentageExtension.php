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

namespace Augias\CoreBundle\Twig\Extension;

use Augias\CoreBundle\Intl\LocalisedNumber;
use Stringable;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * `row.rate|percentage`: "20 %" for the "20.0000" a tax rate is stored as.
 */
final readonly class PercentageExtension
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    #[AsTwigFilter('percentage')]
    public function percentage(string | int | float | Stringable | null $rate): string
    {
        return null === $rate ? '' : LocalisedNumber::percentage((string) $rate, $this->translator->getLocale());
    }
}
