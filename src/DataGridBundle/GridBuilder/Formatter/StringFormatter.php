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

namespace Augias\DataGridBundle\GridBuilder\Formatter;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;
use Augias\DataGridBundle\GridBuilder\Column\Column;
use Augias\DataGridBundle\GridBuilder\Column\StringColumn;
use Stringable;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\SyntaxError;
use function htmlspecialchars;
use function is_bool;
use function is_numeric;
use function is_object;
use function is_string;
use function method_exists;
use function spl_object_hash;
use function sprintf;

/**
 * @see \Augias\DataGridBundle\Tests\GridBuilder\Formatter\StringFormatterTest
 */
final readonly class StringFormatter implements FormatterInterface
{
    public function __construct(
        private Environment $twig
    ) {
    }

    /**
     * @throws SyntaxError|LoaderError
     */
    public function format(Column $column, mixed $value): string | TranslatableMessage
    {
        assert($column instanceof StringColumn);

        if (null !== ($function = $column->getTwigFunction())) {
            return $this->twig->createTemplate(sprintf('{{ %s(value) }}', $function))->render(['value' => $value]);
        }

        if (is_string($value)) {
            return $this->escape($value);
        }

        if (is_object($value)) {
            // TranslatableMessage is neither Stringable nor has __toString, so it would
            // otherwise fall through to spl_object_hash(). GridFieldRenderer translates
            // it once it gets back a TranslatableInterface.
            if ($value instanceof TranslatableMessage) {
                return $value;
            }

            if ($value instanceof Stringable || method_exists($value, '__toString')) {
                return $this->escape($value->__toString());
            }

            return spl_object_hash($value);
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return '';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
