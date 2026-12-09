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

namespace Augias\ElectronicInvoicingBundle\Manager;

use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Enum\ElectronicInvoiceProcessingStatus;
use Augias\ElectronicInvoicingBundle\Enum\ElectronicInvoicingProblem;
use Augias\ElectronicInvoicingBundle\Provider\ElectronicInvoiceProviderRegistry;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicInvoiceProviderSettingRepository;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Form\Type\TaxIdentifierType;
use Doctrine\ORM\EntityManagerInterface;
use function in_array;

/**
 * Central place for "can this invoice be sent electronically, and doing so" —
 * shared by the explicit "Send electronic invoice" action and the automatic
 * transmission fired when an invoice or a credit note is issued (see the
 * InvoiceBundle workflow listeners),
 * so eligibility and submission bookkeeping stay in one place.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Manager\ElectronicInvoiceManagerTest
 */
final readonly class ElectronicInvoiceManager implements ElectronicInvoiceManagerInterface
{
    /**
     * Why an invoice of nothing but disbursements was not sent. The
     * disbursements go out on a note of their own, which is not an invoice
     * and stays outside e-invoicing — so such an invoice has no line left to
     * transmit, and an empty e-invoice is not one.
     */
    public const string ONLY_DISBURSEMENTS = 'einvoicing.send.only_disbursements';

    public function __construct(
        private SystemConfig $systemConfig,
        private ElectronicInvoiceProviderRegistry $registry,
        private ElectronicInvoiceProviderSettingRepository $settingRepository,
        private EntityManagerInterface $entityManager,
        private ElectronicInvoicingAlerts $alerts,
    ) {
    }

    public function isEligible(Invoice | CreditNote $invoice): bool
    {
        if ($this->systemConfig->get(SystemConfig::ELECTRONIC_INVOICING_CONFIG_PATH) !== '1') {
            return false;
        }

        if (! $this->registry->hasActiveProvider()) {
            return false;
        }

        return $this->clientHasFrenchCompanyNumber($invoice);
    }

    public function send(Invoice | CreditNote $invoice): ElectronicInvoiceSubmission
    {
        // Issuing transmits, and so does sending by email, the manual "send
        // electronically" action, and the subscription invoices: a document
        // the platform already accepted is never deposited a second time —
        // unless the platform rejected it since, which leaves it unissued.
        $accepted = $this->acceptedSubmission($invoice);

        if ($accepted instanceof ElectronicInvoiceSubmission) {
            return $accepted;
        }

        $activeSetting = $this->settingRepository->findActive();

        if ($this->hasOnlyDisbursements($invoice)) {
            $submission = $this->submissionFor($invoice);
            $submission
                ->setProvider($activeSetting instanceof ElectronicInvoiceProviderSetting ? $activeSetting->getProvider() : '')
                ->setSuccess(false)
                ->setMessage(self::ONLY_DISBURSEMENTS);

            $this->entityManager->persist($submission);
            $this->entityManager->flush();

            return $submission;
        }

        $result = $this->registry->send($invoice);

        $submission = $this->submissionFor($invoice);
        $submission
            ->setProvider($activeSetting instanceof ElectronicInvoiceProviderSetting ? $activeSetting->getProvider() : '')
            ->setSuccess($result->success)
            ->setExternalReference($result->externalReference)
            ->setMessage($result->message);

        $this->entityManager->persist($submission);
        $this->entityManager->flush();

        // Sent from cron for a recurring invoice, or for a SaaS subscription,
        // nobody is there to see the page say so.
        if (! $result->success) {
            $this->alerts->raise($invoice->getCompany(), ElectronicInvoicingProblem::SendFailed, $invoice instanceof Invoice ? $invoice : null, $result->message);
        }

        return $submission;
    }

    public function wasAccepted(Invoice | CreditNote $document): bool
    {
        return $this->acceptedSubmission($document) instanceof ElectronicInvoiceSubmission;
    }

    public function wasRefused(Invoice | CreditNote $document): bool
    {
        $accepted = $this->acceptedSubmission($document);

        return $accepted instanceof ElectronicInvoiceSubmission && ElectronicInvoiceProcessingStatus::Refused === $this->statusOf($accepted);
    }

    /**
     * The deposit the platform still holds: one it took, and did not reject
     * afterwards. A rejection (fr:213, fr:501) means the invoice was never
     * issued, so it goes out again once corrected; a refusal by the client
     * (fr:210) does not — that invoice exists, and a credit note cancels it.
     */
    private function acceptedSubmission(Invoice | CreditNote $document): ?ElectronicInvoiceSubmission
    {
        foreach ($document->getElectronicInvoiceSubmissions() as $submission) {
            if ($submission->isSuccess() && ElectronicInvoiceProcessingStatus::Rejected !== $this->statusOf($submission)) {
                return $submission;
            }
        }

        return null;
    }

    /**
     * What the provider that took it makes of it; a provider since removed
     * leaves the deposit as taken.
     */
    private function statusOf(ElectronicInvoiceSubmission $submission): ElectronicInvoiceProcessingStatus
    {
        $provider = $this->registry->get($submission->getProvider());

        return $provider !== null ? $provider->resolveProcessingStatus($submission) : ElectronicInvoiceProcessingStatus::Pending;
    }

    private function submissionFor(Invoice | CreditNote $document): ElectronicInvoiceSubmission
    {
        $submission = new ElectronicInvoiceSubmission();
        $document instanceof Invoice ? $submission->setInvoice($document) : $submission->setCreditNote($document);
        // Kept on the document too, so a second send in the same request sees it.
        $document->getElectronicInvoiceSubmissions()->add($submission);

        return $submission;
    }

    private function hasOnlyDisbursements(Invoice | CreditNote $document): bool
    {
        if ($document instanceof Invoice) {
            return $document->hasOnlyDisbursements();
        }

        if ($document->getLines()->isEmpty()) {
            return false;
        }

        foreach ($document->getLines() as $line) {
            if (! $line->isDisbursement() && ! $line->isNote()) {
                return false;
            }
        }

        return true;
    }

    /**
     * A business with a SIRET or a SIREN: either names a French company, and
     * the Factur-X identifies the buyer by its SIREN anyway. A private
     * individual is reported, not invoiced electronically, whatever
     * identifiers are left on the record.
     */
    private function clientHasFrenchCompanyNumber(Invoice | CreditNote $invoice): bool
    {
        $client = $invoice->getClient();

        if ($client === null || ! $client->isCompany()) {
            return false;
        }

        foreach ($client->getTaxIdentifiers() as $identifier) {
            if (in_array($identifier->getLabel(), [TaxIdentifierType::SIRET, TaxIdentifierType::SIREN], true) && $identifier->getValue() !== null && $identifier->getValue() !== '') {
                return true;
            }
        }

        return false;
    }
}
