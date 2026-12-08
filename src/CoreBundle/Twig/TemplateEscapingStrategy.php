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

namespace Augias\CoreBundle\Twig;

use Twig\FileExtensionEscapingStrategy;
use function str_ends_with;

/**
 * Twig takes ".txt.twig" for plain text, but ".text.twig" for HTML: the text
 * version of an email read "Frites &amp; Co".
 *
 * @see \Augias\CoreBundle\Tests\Twig\TemplateEscapingStrategyTest
 */
final class TemplateEscapingStrategy
{
    public function guess(string $name): string | false
    {
        return str_ends_with($name, '.text.twig') ? false : FileExtensionEscapingStrategy::guess($name);
    }
}
