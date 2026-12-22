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

namespace Augias\CoreBundle\Billing;

use DateTimeImmutable;
use DateTimeInterface;
use function preg_match;

/**
 * When a new invoice is due. The date opened empty although the terms said
 * "Paiement à 30 jours" (recette du 22/12/2026): the invoice was never overdue
 * and never reminded.
 *
 * Thirty days, unless the invoice's own terms say another delay: the two are
 * printed on the same page and must not contradict each other.
 *
 * @see \Augias\CoreBundle\Tests\Billing\PaymentTermTest
 */
final class PaymentTerm
{
    public const int DEFAULT_DAYS = 30;

    private const string DELAY = '/\b(?:paiement|règlement|payable|payment|due)\b[^.\n\d]{0,30}\b(\d{1,3})\s*(?:jours|days)\b(\s*(?:fin\s+de\s+mois|end\s+of\s+(?:the\s+)?month))?/iu';

    private const string ON_RECEIPT = '/\b(?:paiement|règlement|payable|payment|due)\b[^.\n\d]{0,15}(?:à\s+réception|comptant|(?:up)?on\s+receipt)/iu';

    public static function dueDate(?string $terms, ?DateTimeInterface $invoiceDate): ?DateTimeImmutable
    {
        if (! $invoiceDate instanceof DateTimeInterface) {
            return null;
        }

        $date = DateTimeImmutable::createFromInterface($invoiceDate)->setTime(0, 0);

        if (1 === preg_match(self::DELAY, (string) $terms, $match)) {
            $due = $date->modify('+' . (int) $match[1] . ' days');

            return isset($match[2]) ? $due->modify('last day of this month') : $due;
        }

        if (1 === preg_match(self::ON_RECEIPT, (string) $terms)) {
            return $date;
        }

        return $date->modify('+' . self::DEFAULT_DAYS . ' days');
    }
}
