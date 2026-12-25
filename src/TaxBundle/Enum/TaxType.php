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

namespace Augias\TaxBundle\Enum;

enum TaxType: string
{
    case Inclusive = 'Inclusive';
    case Exclusive = 'Exclusive';
    case FlatRate = 'Flat Rate';

    /**
     * The translation key of the label, for anything a user reads. getLabel()
     * stays the English name.
     */
    public function labelKey(): string
    {
        return match ($this) {
            self::Inclusive => 'tax.inclusive',
            self::Exclusive => 'tax.exclusive',
            self::FlatRate => 'tax.flat_rate',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Inclusive => 'Inclusive',
            self::Exclusive => 'Exclusive',
            self::FlatRate => 'Flat Rate',
        };
    }
}
