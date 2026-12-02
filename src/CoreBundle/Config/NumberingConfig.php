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

namespace Augias\CoreBundle\Config;

use Augias\CoreBundle\Generator\BillingIdGenerator\AutoIncrementIdGenerator;
use Augias\SettingsBundle\DTO\Config;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;

/**
 * The numbering settings every series has besides its prefix and suffix,
 * kept in one place so invoices, quotes and credit notes are seeded alike.
 *
 * - `first_number`: where a new series starts, to carry on the numbering of
 *   the software used before. Read only while the series is empty.
 * - `digits`: the least number of digits, padded with zeros (4 gives 0001).
 * - `yearly_reset`: start again at 1 every January, when the year is part of
 *   the number.
 *
 * @see \Augias\CoreBundle\Tests\Config\NumberingConfigTest
 */
final class NumberingConfig
{
    /**
     * Four digits for a company created from now on, so numbers line up and
     * sort as text up to 9999. Existing companies are given 1 by their
     * migration, which keeps their numbers as they were.
     */
    public const string DEFAULT_DIGITS = '4';

    /**
     * @param 'invoice'|'quote'|'credit_note' $section
     *
     * @return list<Config>
     */
    public static function forSeries(string $section): array
    {
        return [
            new Config(
                $section . '/id_generation/first_number',
                '1',
                'settings.page.numbering.first_number_help',
                IntegerType::class,
                ['attr' => ['min' => 1]],
            ),
            new Config(
                $section . '/id_generation/digits',
                self::DEFAULT_DIGITS,
                'settings.page.numbering.digits_help',
                IntegerType::class,
                ['attr' => ['min' => 1, 'max' => AutoIncrementIdGenerator::MAX_DIGITS]],
            ),
            // Off: the series carries on from one year to the next unless the
            // company asks otherwise.
            new Config(
                $section . '/id_generation/yearly_reset',
                '0',
                'settings.page.numbering.yearly_reset_help',
                CheckboxType::class,
            ),
        ];
    }
}
