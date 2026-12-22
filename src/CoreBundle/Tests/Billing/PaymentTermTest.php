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

namespace Augias\CoreBundle\Tests\Billing;

use Augias\CoreBundle\Billing\PaymentTerm;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentTerm::class)]
final class PaymentTermTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function terms(): iterable
    {
        yield 'no terms' => [null, '2027-01-21'];
        yield 'terms without a delay' => ['Pas d’escompte pour paiement anticipé.', '2027-01-21'];
        yield 'the default terms' => ["Paiement à 30 jours.\nIndemnité forfaitaire de 40 €.", '2027-01-21'];
        yield 'another delay' => ['Paiement à 45 jours.', '2027-02-05'];
        yield 'counted from the invoice date' => ['Paiement sous 15 jours à compter de la date de facture.', '2027-01-06'];
        yield 'English' => ['Payment within 60 days.', '2027-02-20'];
        yield 'end of month' => ['Paiement à 30 jours fin de mois.', '2027-01-31'];
        yield 'on receipt' => ['Paiement à réception de facture.', '2026-12-22'];
        yield 'a delay that is not the payment’s' => ['Rétractation possible pendant 14 jours.', '2027-01-21'];
    }

    #[DataProvider('terms')]
    public function testTheDueDateIsTheOneTheTermsAnnounce(?string $terms, string $due): void
    {
        self::assertSame($due, PaymentTerm::dueDate($terms, new DateTimeImmutable('2026-12-22 15:30'))?->format('Y-m-d'));
    }

    public function testNoInvoiceDateNoDueDate(): void
    {
        self::assertNull(PaymentTerm::dueDate('Paiement à 30 jours.', null));
    }
}
