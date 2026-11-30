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

namespace Augias\InvoiceBundle\Twig\Components;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Repository\ClientRepository;
use Augias\CoreBundle\Billing\TotalCalculator;
use Augias\CoreBundle\Contracts\EmailVerificationGateInterface;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Twig\Components\ManagesNoteLines;
use Augias\InvoiceBundle\DTO\CreditNoteFormDTO;
use Augias\InvoiceBundle\Email\CreditNoteEmail;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceManagerInterface;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Form\Type\CreditNoteType;
use Augias\InvoiceBundle\Manager\CreditNoteFormManager;
use Augias\InvoiceBundle\Model\CreditNoteGraph;
use Augias\InvoiceBundle\Repository\CreditNoteRepository;
use Augias\MoneyBundle\Calculator;
use Augias\MoneyBundle\Currency\CurrencyScale;
use Augias\TaxBundle\Service\TaxAvailability;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\LiveCollectionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;
use Symfony\UX\TwigComponent\Attribute\PostMount;
use function assert;

/**
 * Much thinner than {@see CreateInvoice}: no inline client creation, no
 * catalogue picker, no custom fields. A credit note answers to something that
 * already happened, so the client is always known and usually the invoice too.
 *
 * @see \Augias\InvoiceBundle\Tests\Twig\Components\CreateCreditNoteTest
 */
#[AsLiveComponent]
final class CreateCreditNote extends AbstractController
{
    use DefaultActionTrait;
    use LiveCollectionTrait;
    use ManagesNoteLines;

    /**
     * Not a LiveProp: the live state lives in $formValues, and the DTO is
     * rebuilt from it on every render.
     *
     * Initialised in the constructor because a re-render builds the component
     * again from its LiveProps alone, with no mount to hand it one — and
     * instantiateForm() reads it immediately. Left uninitialized, the first
     * interaction on the form dies before the form is even built.
     */
    public CreditNoteFormDTO $dto;

    #[LiveProp(writable: false)]
    public bool $isEdit = false;

    #[LiveProp(writable: false, fieldName: 'creditNoteEntity')]
    public ?CreditNote $creditNote = null;

    public function __construct(
        private readonly TaxAvailability $taxAvailability,
        private readonly ClientRepository $clientRepository,
        private readonly TotalCalculator $totalCalculator,
        private readonly CreditNoteFormManager $formManager,
        private readonly EntityManagerInterface $entityManager,
        private readonly WorkflowInterface $creditNoteStateMachine,
        private readonly MailerInterface $mailer,
        private readonly RouterInterface $router,
        private readonly EmailVerificationGateInterface $emailVerificationGate,
        private readonly Calculator $calculator,
        private readonly CurrencyScale $currencyScale,
        private readonly CreditNoteRepository $creditNoteRepository,
        private readonly ElectronicInvoiceManagerInterface $electronicInvoiceManager,
    ) {
        $this->dto = new CreditNoteFormDTO();
    }

    /**
     * Runs after submitFormOnRender(), so the DTO already carries what was
     * typed.
     *
     * @throws MathException
     */
    /**
     * Opened from an invoice, the credit note already has lines: its totals are
     * worked out before the first render rather than at the first change.
     * Before initializeForm() (priority 0), so the form starts with them.
     *
     * @throws MathException
     */
    #[PostMount(priority: 5)]
    public function calculateTotalsOnMount(): void
    {
        $this->calculateTotals();
    }

    #[PreReRender(priority: -10)]
    public function calculateTotals(): void
    {
        try {
            $draft = $this->formManager->createFromDTO($this->dto);
        } catch (InvalidArgumentException) {
            // No client picked yet — there is nothing to total.
            $this->dto->total = '0';
            $this->dto->baseTotal = '0';
            $this->dto->tax = '0';

            return;
        }

        $this->totalCalculator->calculateTotals($draft);

        $this->dto->total = (string) $draft->getTotal();
        $this->dto->baseTotal = (string) $draft->getBaseTotal();
        $this->dto->tax = (string) $draft->getTax();
    }

    /**
     * @return FormInterface<mixed>
     */
    protected function instantiateForm(): FormInterface
    {
        $options = [];

        if ($this->dto->client instanceof Client) {
            $options['currency'] = $this->dto->client->getCurrency();
        } elseif (($this->formValues['client'] ?? '') !== '') {
            $client = $this->clientRepository->find($this->formValues['client']);
            $options['currency'] = $client?->getCurrency();
        }

        return $this->createForm(CreditNoteType::class, $this->dto, $options);
    }

    #[LiveAction]
    public function clearClient(): void
    {
        $this->formValues['client'] = null;
        $this->formValues['users'] = [];
        $this->formValues['creditedInvoice'] = null;
    }

    #[LiveAction]
    public function saveDraft(): ?Response
    {
        return $this->persist(false, false);
    }

    /**
     * Issuing is the gesture that fixes the document. Nothing undoes it.
     */
    #[LiveAction]
    public function saveIssue(): ?Response
    {
        return $this->persist(true, false);
    }

    #[LiveAction]
    public function saveSend(): ?Response
    {
        if ($this->emailVerificationGate->isGated()) {
            $this->addFlash('error', 'email_verification.flash.send_invoice');

            return null;
        }

        return $this->persist(true, true);
    }

    /**
     * What issuing or sending is about to do, said before it does it: the
     * credit note gets its final number, goes through the electronic
     * invoicing platform as soon as it is issued (to an eligible business
     * client), and, when sent, by email to the contacts.
     *
     * @return array{validates: bool, electronic: bool, emails: list<string>}
     */
    #[ExposeInTemplate]
    public function sendSummary(): array
    {
        $validates = ! $this->creditNote instanceof CreditNote || ! $this->creditNote->isIssued();

        $emails = [];

        foreach ($this->dto->users as $contact) {
            $email = $contact->getEmail();

            if ($email !== null && $email !== '') {
                $emails[] = $email;
            }
        }

        $electronic = false;

        if ($validates && $this->dto->client instanceof Client) {
            $probe = new CreditNote();
            $probe->setClient($this->dto->client);
            $electronic = $this->electronicInvoiceManager->isEligible($probe);
        }

        return ['validates' => $validates, 'electronic' => $electronic, 'emails' => $emails];
    }

    /**
     * The credited invoice's discount, shown for what it is: carried over from
     * the invoice, not a reduction typed on the credit note.
     */
    #[ExposeInTemplate]
    public function invoiceDiscount(): ?Discount
    {
        $invoice = $this->dto->creditedInvoice;

        if (! $invoice instanceof Invoice) {
            return null;
        }

        $discount = $invoice->getDiscount();

        if (Discount::TYPE_MONEY === $discount->getType()) {
            return $discount->getValueMoney()->isZero() ? null : $discount;
        }

        return ($discount->getValuePercentage() ?? 0.0) > 0 ? $discount : null;
    }

    /**
     * The invoice this credit note answers to, at a glance: what it charged,
     * what is still owed on it, and what credit notes already took back, so
     * the user does not credit it twice.
     *
     * @return array{invoice: Invoice, total: string, balance: string, alreadyCredited: string}|null
     */
    #[ExposeInTemplate]
    public function creditedInvoiceSummary(): ?array
    {
        $invoice = $this->dto->creditedInvoice;

        if (! $invoice instanceof Invoice) {
            return null;
        }

        return [
            'invoice' => $invoice,
            'total' => (string) $invoice->getTotal(),
            'balance' => (string) $invoice->getBalance(),
            'alreadyCredited' => (string) $this->creditNoteRepository->issuedTotalFor($invoice, $this->creditNote),
        ];
    }

    /**
     * Fills the credit note with the credited invoice's lines, as they were
     * invoiced: price, quantity, unit, taxes, disbursement and note marks. The
     * lines typed so far are replaced; trim the copy to credit only part.
     *
     * Works on the form values, like the catalogue on an invoice: the DTO is
     * rebuilt from them on every render, so lines set on it would be lost.
     */
    #[LiveAction]
    public function copyInvoiceLines(): void
    {
        $invoice = $this->dto->creditedInvoice;

        if (! $invoice instanceof Invoice && ($this->formValues['creditedInvoice'] ?? '') !== '') {
            $found = $this->entityManager->getRepository(Invoice::class)->find($this->formValues['creditedInvoice']);
            $invoice = $found instanceof Invoice ? $found : null;
        }

        if (! $invoice instanceof Invoice) {
            return;
        }

        $currency = $invoice->getClient()?->getCurrency();
        $lines = [];

        foreach ($invoice->getLines() as $line) {
            $values = [
                'description' => (string) $line->getDescription(),
                'price' => null === $currency
                    ? (string) $line->getPrice()
                    : (string) $this->currencyScale->toMajorUnit($line->getPrice(), $currency),
                'qty' => (string) $line->getQty(),
                'unit' => $line->getUnit()->value,
                'position' => (string) $line->getPosition(),
            ];

            if ($line->isDisbursement()) {
                $values['disbursement'] = '1';
            }

            if ($line->isNote()) {
                $values['note'] = '1';
            }

            // The form only has these fields where tax is offered.
            if ($this->hasTax()) {
                $values['supplyType'] = $line->getSupplyType()->value;
                $values['taxes'] = [];

                foreach ($line->getTaxes() as $lineTax) {
                    $tax = $lineTax->getTax();

                    if (null !== $tax) {
                        $values['taxes'][] = ['tax' => (string) $tax->getId()];
                    }
                }
            }

            $lines[] = $values;
        }

        $this->formValues['lines'] = $lines;

        // The invoice's subject too, unless one was typed already.
        if (($this->formValues['subject'] ?? '') === '' && null !== $invoice->getSubject()) {
            $this->formValues['subject'] = $invoice->getSubject();
        }
    }

    #[ExposeInTemplate]
    public function hasTax(): bool
    {
        return $this->taxAvailability->isOffered();
    }

    #[ExposeInTemplate]
    public function hasTermsOrNotes(): bool
    {
        return (null !== $this->dto->terms && '' !== $this->dto->terms)
            || (null !== $this->dto->notes && '' !== $this->dto->notes);
    }

    /**
     * Recalculated from the lines rather than read off the DTO: a percentage
     * discount is worked out against baseTotal, and that arrives as a
     * hidden field the browser maintains. While a line is being edited it
     * lags, and a discount read against a stale zero shows as none at all.
     */
    #[ExposeInTemplate]
    public function getDiscountAmount(): string
    {
        try {
            $draft = $this->formManager->createFromDTO($this->dto);
        } catch (InvalidArgumentException) {
            return '0';
        }

        $this->totalCalculator->calculateTotals($draft);

        return (string) $this->calculator->calculateDiscount($draft);
    }

    private function persist(bool $issue, bool $send): ?Response
    {
        $this->submitForm();

        $form = $this->getForm();

        if (! $form->isValid()) {
            return null;
        }

        $dto = $form->getData();
        assert($dto instanceof CreditNoteFormDTO);

        if ($this->isEdit) {
            assert($this->creditNote instanceof CreditNote);
            $creditNote = $this->creditNote;
            $this->formManager->updateFromDTO($creditNote, $dto);
        } else {
            $creditNote = $this->formManager->createFromDTO($dto);
            $this->entityManager->persist($creditNote);
        }

        if ($issue && $this->creditNoteStateMachine->can($creditNote, CreditNoteGraph::TRANSITION_ISSUE)) {
            $this->creditNoteStateMachine->apply($creditNote, CreditNoteGraph::TRANSITION_ISSUE);
            $creditNote->setIssuedAt(CarbonImmutable::now());
        }

        $this->totalCalculator->calculateTotals($creditNote);
        $this->entityManager->flush();

        if ($send) {
            if ($creditNote->getUsers()->isEmpty()) {
                $this->addFlash('error', 'credit_note.send.no_recipients');
            } else {
                $this->mailer->send(new CreditNoteEmail($creditNote));
            }
        }

        $this->addFlash('success', $this->isEdit ? 'credit_note.edit.success' : 'credit_note.create.success');

        return $this->redirect(
            $this->router->generate('_credit_notes_view', ['id' => $creditNote->getId()]),
        );
    }

    public function canAddLines(): bool
    {
        return $this->dto->client instanceof Client || ($this->formValues['client'] ?? '') !== '';
    }
}
