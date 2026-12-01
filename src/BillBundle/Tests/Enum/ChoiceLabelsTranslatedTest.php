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

namespace Augias\BillBundle\Tests\Enum;

use Augias\BillBundle\Enum\BillPaymentMethod;
use Augias\BillBundle\Enum\BillStatus;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Enum\RecurringInvoiceStatus;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\QuoteBundle\Enum\QuoteStatus;
use BackedEnum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Lists a user picks from were shown in English whatever the language: the
 * payment method of a purchase bill, the status filters of the grids
 * (app-test, 01/12/2026). Every choice has its words in each language.
 */
#[CoversClass(BillPaymentMethod::class)]
final class ChoiceLabelsTranslatedTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'fr' => ['fr'];
        yield 'en' => ['en'];
    }

    #[DataProvider('locales')]
    public function testEveryPaymentMethodOfAPurchaseBillHasItsWords(string $locale): void
    {
        foreach (BillPaymentMethod::cases() as $method) {
            self::assertNotSame($method->translationKey(), $this->translator()->trans($method->translationKey(), [], 'messages', $locale), $method->value);
        }
    }

    #[DataProvider('locales')]
    public function testEveryStatusAGridFiltersOnHasItsWords(string $locale): void
    {
        /** @var list<class-string<BackedEnum>> $enums */
        $enums = [InvoiceStatus::class, QuoteStatus::class, CreditNoteStatus::class, PaymentStatus::class, BillStatus::class, RecurringInvoiceStatus::class];

        foreach ($enums as $enum) {
            foreach ($enum::cases() as $case) {
                $key = 'status.' . $case->value;
                self::assertNotSame($key, $this->translator()->trans($key, [], 'messages', $locale), $enum . '::' . $case->name);
            }
        }

        self::assertSame('Choisir une valeur', $this->translator()->trans('datagrid.filter.choose', [], 'messages', 'fr'));
    }

    private function translator(): TranslatorInterface
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return $translator;
    }
}
