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

namespace Augias\InvoiceBundle\Exception;

use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\MoneyBundle\Currency\CurrencyScale;
use Brick\Math\BigNumber;
use DomainException;
use NumberFormatter;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function sprintf;

/**
 * A credit note that cannot be used that way. The message, in English, is for
 * the assistant and the logs; a page shows the translation.
 */
final class AllocationException extends DomainException implements TranslatableInterface
{
    private string $reason = '';

    private ?CreditNote $creditNote = null;

    private ?BigNumber $remaining = null;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        $parameters = ['%number%' => (string) $this->creditNote?->getCreditNoteId()];

        if ($this->remaining instanceof BigNumber && $this->creditNote instanceof CreditNote) {
            $currency = $this->creditNote->getClient()->getCurrency();
            $parameters['%remaining%'] = (string) new NumberFormatter($locale ?? $translator->getLocale(), NumberFormatter::CURRENCY)
                ->formatCurrency(new CurrencyScale()->toMajorUnit($this->remaining, $currency), $currency->getCode());
        }

        return $translator->trans('credit_note.allocation.refused.' . $this->reason, $parameters, null, $locale);
    }

    private static function because(string $reason, string $message, ?CreditNote $creditNote = null, ?BigNumber $remaining = null): self
    {
        $exception = new self($message);
        $exception->reason = $reason;
        $exception->creditNote = $creditNote;
        $exception->remaining = $remaining;

        return $exception;
    }

    public static function notIssued(CreditNote $creditNote): self
    {
        return self::because('not_issued', sprintf(
            'Credit note %s has not been issued, so nothing is owed on it yet.',
            $creditNote->getCreditNoteId(),
        ), $creditNote);
    }

    public static function notPositive(): self
    {
        return self::because('not_positive', 'An allocation has to be for a positive amount.');
    }

    public static function exceedsRemaining(CreditNote $creditNote, BigNumber $remaining): self
    {
        return self::because('exceeds_remaining', sprintf(
            'Credit note %s has only %s left to allocate.',
            $creditNote->getCreditNoteId(),
            (string) $remaining,
        ), $creditNote, $remaining);
    }

    public static function offsetNeedsAnInvoice(): self
    {
        return self::because('needs_invoice', 'Setting a credit note against an invoice needs the invoice.');
    }

    public static function refundTakesNoInvoice(): self
    {
        return self::because('refund_with_invoice', 'A refund is money leaving, not an offset against an invoice.');
    }

    public static function wrongClient(CreditNote $creditNote): self
    {
        return self::because('wrong_client', sprintf(
            'Credit note %s can only be set against invoices of the client it was raised for.',
            $creditNote->getCreditNoteId(),
        ), $creditNote);
    }
}
