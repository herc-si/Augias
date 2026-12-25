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

namespace Augias\InvoiceBundle\Manager;

use Augias\CoreBundle\Billing\DefaultTerms;
use Augias\CoreBundle\Billing\PaymentTerm;
use Augias\CoreBundle\Billing\TermsDocument;
use Augias\CoreBundle\Company\DocumentLanguage;
use Augias\CoreBundle\Enum\CustomFieldTarget;
use Augias\CoreBundle\Service\CustomField\CustomFieldValueCopier;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Entity\RecurringInvoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Event\InvoiceEvent;
use Augias\InvoiceBundle\Event\InvoiceEvents;
use Augias\InvoiceBundle\Exception\InvalidTransitionException;
use Augias\InvoiceBundle\Model\Graph;
use Augias\InvoiceBundle\Notification\InvoiceStatusNotification;
use Augias\NotificationBundle\Notification\NotificationManager;
use Augias\QuoteBundle\Entity\Quote;
use Augias\TaxBundle\Service\TaxSnapshotCopier;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use IntlDateFormatter;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerExceptionInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function str_replace;

/**
 * @see \Augias\InvoiceBundle\Tests\Manager\InvoiceManagerTest
 */
class InvoiceManager
{
    private readonly ObjectManager $entityManager;

    public function __construct(
        ManagerRegistry $doctrine,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly WorkflowInterface $invoiceStateMachine,
        private readonly NotificationManager $notification,
        private readonly ClockInterface $clock,
        private readonly CustomFieldValueCopier $customFieldValueCopier,
        private readonly TaxSnapshotCopier $taxSnapshotCopier = new TaxSnapshotCopier(),
        private readonly ?DefaultTerms $defaultTerms = null,
        private readonly ?TranslatorInterface $translator = null,
        private readonly ?DocumentLanguage $language = null,
    ) {
        $this->entityManager = $doctrine->getManager();
    }

    /**
     * @throws MathException|ContainerExceptionInterface
     */
    public function createFromQuote(Quote $quote): Invoice
    {
        return $this->createFromObject($quote, freezeSnapshots: false)
            ->setQuote($quote);
    }

    /**
     * The quote's content, to open the invoice form with: not tied to the
     * quote yet, which happens when the form is saved.
     */
    public function draftFromQuote(Quote $quote): Invoice
    {
        $invoice = $this->createFromObject($quote, freezeSnapshots: false);

        // The contacts are the client's, already saved: holding this unsaved
        // invoice in their list would make any flush of the request fail on
        // it. The invoice keeps them, for the form to show.
        foreach ($invoice->getUsers() as $contact) {
            $contact->removeInvoice($invoice);
        }

        return $invoice;
    }

    /**
     * @throws MathException|ContainerExceptionInterface
     */
    public function createFromRecurring(RecurringInvoice $recurringInvoice): Invoice
    {
        $invoice = $this->createFromObject($recurringInvoice, freezeSnapshots: true);
        $invoice->setRecurringInvoice($recurringInvoice);

        $now = CarbonImmutable::instance($this->clock->now());
        $locale = $this->language?->of($recurringInvoice->getCompany()) ?? $this->translator?->getLocale() ?? 'en';

        /** @var Line $item */
        foreach ($invoice->getLines() as $item) {
            $description = $item->getDescription();

            $description = str_replace(
                [
                    '{day}',
                    '{day_name}',
                    '{month}',
                    '{year}',
                ],
                [
                    $now->day,
                    (string) IntlDateFormatter::formatObject($now, 'EEEE', $locale),
                    (string) IntlDateFormatter::formatObject($now, 'LLLL', $locale),
                    $now->year,
                ],
                $description
            );

            $item->setDescription($description);
        }

        return $invoice;
    }

    /**
     * @throws MathException|ContainerExceptionInterface
     */
    private function createFromObject(RecurringInvoice | Quote $object, bool $freezeSnapshots = false): Invoice
    {
        /** @var RecurringInvoice|Quote $object */
        $invoice = new Invoice();

        $now = $this->clock->now();
        $freezeAt = $freezeSnapshots ? $now : null;

        $invoice->setCreated($now);
        $invoice->setInvoiceDate($now);
        $invoice->setClient($object->getClient());
        $invoice->setBaseTotal($object->getBaseTotal());
        $invoice->setDiscount($object->getDiscount());
        $invoice->setSubject($object->getSubject());
        $invoice->setNotes($object->getNotes());
        $invoice->setTotal($object->getTotal());
        $invoice->setTerms($this->termsFrom($object));

        // Not on a schedule's invoices: nobody reads them before they leave,
        // and a due date starts reminders its client never had.
        if ($object instanceof Quote) {
            $invoice->setDue(PaymentTerm::dueDate($invoice->getTerms(), $now));
        }

        $invoice->setBalance($invoice->getTotal());
        $invoice->setCompany($object->getCompany());
        // No number: the invoice takes one when it is finalised
        // (NumberOnFinaliseListener), whether it comes from a quote or a
        // recurring schedule.

        foreach ($object->getUsers() as $user) {
            $invoice->addUser($user);
        }

        $invoice->setTax($object->getTax());

        /** @var \Augias\QuoteBundle\Entity\Line $item */
        foreach ($object->getLines() as $item) {
            $invoiceItem = new Line();
            $invoiceItem->setCreated($now);
            $invoiceItem->setTotal($item->getTotal());
            $invoiceItem->setDescription($item->getDescription());
            $invoiceItem->setPrice($item->getPrice());
            $invoiceItem->setQty($item->getQty());
            $invoiceItem->setSupplyType($item->getSupplyType());
            $invoiceItem->setUnit($item->getUnit());
            $invoiceItem->setNote($item->isNote());
            $invoiceItem->setPosition($item->getPosition());

            // Snapshot fresh LineTax rows so the new invoice owns its own tax history.
            $invoiceItem->getTaxes()->clear();
            foreach ($item->getTaxes() as $sourceLineTax) {
                $invoiceItem->addTax($this->taxSnapshotCopier->copyLineTax($sourceLineTax, $freezeAt));
            }

            $invoice->addLine($invoiceItem);
        }

        foreach ($object->getInvoiceTaxes() as $sourceInvoiceTax) {
            $invoice->addInvoiceTax($this->taxSnapshotCopier->copyInvoiceTax($sourceInvoiceTax, $freezeAt));
        }

        return $invoice;
    }

    /**
     * @throws InvalidTransitionException
     */
    public function create(Invoice $invoice): Invoice
    {
        // Set the invoice status as new and save, before we transition to the correct status
        $invoice->setStatus(InvoiceStatus::New);
        $this->entityManager->persist($invoice);
        $this->entityManager->flush();

        $this->propagateCustomFields($invoice);

        $this->applyTransition($invoice);

        $this->dispatcher->dispatch(new InvoiceEvent($invoice), InvoiceEvents::INVOICE_PRE_CREATE);

        $this->entityManager->persist($invoice);
        $this->entityManager->flush();

        $this->dispatcher->dispatch(new InvoiceEvent($invoice), InvoiceEvents::INVOICE_POST_CREATE);

        return $invoice;
    }

    private function propagateCustomFields(Invoice $invoice): void
    {
        $invoiceId = $invoice->getId();
        if (! $invoiceId instanceof Ulid) {
            return;
        }

        $quote = $invoice->getQuote();
        if ($quote instanceof Quote && $quote->getId() instanceof Ulid) {
            $this->customFieldValueCopier->copy(
                CustomFieldTarget::QUOTE,
                $quote->getId(),
                CustomFieldTarget::INVOICE,
                $invoiceId,
            );

            return;
        }

        $recurring = $invoice->getRecurringInvoice();
        if ($recurring instanceof RecurringInvoice && $recurring->getId() instanceof Ulid) {
            $this->customFieldValueCopier->copy(
                CustomFieldTarget::INVOICE,
                $recurring->getId(),
                CustomFieldTarget::INVOICE,
                $invoiceId,
            );
        }
    }

    /**
     * @throws InvalidTransitionException
     */
    private function applyTransition(Invoice $invoice): void
    {
        if (! $this->invoiceStateMachine->can($invoice, Graph::TRANSITION_NEW)) {
            throw new InvalidTransitionException(Graph::TRANSITION_NEW);
        }

        $oldStatus = $invoice->getStatus();

        $this->invoiceStateMachine->apply($invoice, Graph::TRANSITION_NEW);

        $newStatus = $invoice->getStatus();

        $parameters = [
            'invoice' => $invoice,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'transition' => Graph::TRANSITION_NEW,
        ];

        $this->notification->sendNotification(new InvoiceStatusNotification($parameters));
    }

    /**
     * A quote's default terms are a quote's ("valid for 30 days"): the invoice
     * made from it takes the invoice's own instead. Terms written for that
     * quote, and a schedule's, come along as they are.
     */
    private function termsFrom(RecurringInvoice | Quote $object): ?string
    {
        $terms = $object->getTerms();

        if ($object instanceof Quote && $this->defaultTerms?->isDefault(TermsDocument::Quote, $terms)) {
            return $this->defaultTerms->forClient(TermsDocument::Invoice, $object->getClient());
        }

        return $terms;
    }
}
