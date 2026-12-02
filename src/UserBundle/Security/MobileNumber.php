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

namespace Augias\UserBundle\Security;

use function preg_match;
use function preg_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * The mobile number an account gives so that HERC SI can reach its holder
 * about the account's security — a text to confirm a second factor reset
 * asked for by mail (Rémi, 02/12/2026). Never printed on a document.
 *
 * Kept without separators, and a French number written « 06… » as
 * « +336… », so the same number is always written the same way.
 *
 * @see \Augias\UserBundle\Tests\Security\MobileNumberTest
 */
final class MobileNumber
{
    /** What the forms accept: digits, an optional leading +, and the usual separators. */
    public const string PATTERN = '/^\+?[0-9][0-9 .()\-]{7,22}$/';

    public static function normalize(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        $digits = (string) preg_replace('/[^0-9+]/', '', $value);

        if (preg_match('/^0[1-9][0-9]{8}$/', $digits) === 1) {
            return '+33' . substr($digits, 1);
        }

        if (str_starts_with($digits, '00') && strlen($digits) > 4) {
            return '+' . substr($digits, 2);
        }

        return $digits;
    }
}
