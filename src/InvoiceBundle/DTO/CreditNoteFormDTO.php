<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\InvoiceBundle\DTO;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\CoreBundle\Entity\Discount;
use Augias\InvoiceBundle\Entity\CreditNoteLine;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\CreditReason;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Form data for a credit note.
 *
 * Deliberately narrower than {@see InvoiceFormDTO}: there is no inline
 * client creation here. A credit note answers to something that already
 * happened, so the client always exists — and usually the invoice does too.
 */
final class CreditNoteFormDTO
{
    #[Assert\NotBlank]
    public ?Client $client = null;

    /**
     * Null for a credit that answers to several invoices, such as an
     * end-of-year rebate: the period then says which.
     */
    public ?Invoice $creditedInvoice = null;

    /** Required when no invoice is named. See {@see \Augias\InvoiceBundle\Entity\CreditNote}. */
    public ?DateTimeImmutable $creditedPeriodStart = null;

    public ?DateTimeImmutable $creditedPeriodEnd = null;

    #[Assert\NotNull]
    public ?CreditReason $reason = null;

    /**
     * Empty for a new document or a draft: the number is taken when it is
     * finalised, not in the form.
     */
    #[Assert\Length(max: 255)]
    public string $creditNoteId = '';

    #[Assert\NotNull]
    public ?DateTimeImmutable $creditNoteDate = null;

    public ?Discount $discount = null;

    /** What the document is about, in a few words. */
    #[Assert\Length(max: 255)]
    public ?string $subject = null;

    public ?string $terms = null;

    public ?string $notes = null;

    public ?string $total = '0';

    public ?string $baseTotal = '0';

    public ?string $tax = '0';

    /**
     * @var Collection<int, CreditNoteLine>
     */
    #[Assert\Valid]
    #[Assert\Count(min: 1)]
    public Collection $lines;

    /**
     * @var Collection<int, Contact>
     */
    #[Assert\Count(min: 1)]
    public Collection $users;

    /**
     * A credit note says what it corrects: an invoice, or the period of the
     * invoices a global rebate answers to.
     */
    #[Assert\Callback]
    public function validateWhatItCorrects(ExecutionContextInterface $context): void
    {
        if ($this->creditedInvoice instanceof Invoice) {
            return;
        }

        if (! $this->creditedPeriodStart instanceof DateTimeImmutable) {
            $context->buildViolation('credit_note.period.required')
                ->atPath('creditedPeriodStart')
                ->addViolation();
        }

        if (! $this->creditedPeriodEnd instanceof DateTimeImmutable) {
            $context->buildViolation('credit_note.period.required')
                ->atPath('creditedPeriodEnd')
                ->addViolation();
        }

        if ($this->creditedPeriodStart instanceof DateTimeImmutable
            && $this->creditedPeriodEnd instanceof DateTimeImmutable
            && $this->creditedPeriodEnd < $this->creditedPeriodStart) {
            $context->buildViolation('credit_note.period.order')
                ->atPath('creditedPeriodEnd')
                ->addViolation();
        }
    }

    public function __construct()
    {
        $this->discount = new Discount();
        $this->lines = new ArrayCollection();
        $this->users = new ArrayCollection();
    }
}
