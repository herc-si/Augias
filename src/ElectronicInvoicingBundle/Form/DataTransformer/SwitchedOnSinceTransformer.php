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

namespace Augias\ElectronicInvoicingBundle\Form\DataTransformer;

use Psr\Clock\ClockInterface;
use Symfony\Component\Form\DataTransformerInterface;
use function is_string;

/**
 * A stored day as a ticked box, and back: the day already stored if the box
 * stays ticked, today if it has just been.
 *
 * @implements DataTransformerInterface<string, bool>
 */
final class SwitchedOnSinceTransformer implements DataTransformerInterface
{
    private ?string $since = null;

    public function __construct(
        private readonly ClockInterface $clock,
        /** Compulsory now: on whatever is posted, kept from the day it was switched on. */
        private readonly bool $locked = false,
    ) {
    }

    public function transform(mixed $value): bool
    {
        $this->since = is_string($value) && '' !== $value ? $value : null;

        return $this->locked || null !== $this->since;
    }

    public function reverseTransform(mixed $value): ?string
    {
        if (! $this->locked && ! (bool) $value) {
            return null;
        }

        return $this->since ?? $this->clock->now()->format('Y-m-d');
    }
}
