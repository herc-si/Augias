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

namespace Augias\InvoiceBundle\Manager;

use Augias\CoreBundle\Response\FlashResponse;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceManager;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceManagerInterface;
use Augias\InvoiceBundle\Entity\Invoice;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;
use function array_key_exists;
use function spl_object_id;

/**
 * Sends an invoice through the electronic invoicing platform when it is
 * issued (SendIssuedInvoiceElectronicallyListener), and tells the button that
 * issued or sent it what happened: the Send action on the invoice page, "Save
 * and send" or "Save and issue" on the form.
 *
 * Electronic invoicing only applies to eligible clients (setting enabled, an
 * active provider, client has a SIRET or a SIREN); sending an invoice to anyone
 * else is unaffected. A failure must not undo the invoice having been issued
 * and emailed, so it only comes back as a flash to show next to the others.
 *
 * @see \Augias\InvoiceBundle\Tests\Action\Transition\SendTest
 * @see \Augias\InvoiceBundle\Tests\Twig\Components\CreateInvoiceTest::testSaveSendAlsoSendsTheElectronicInvoice()
 */
final class ElectronicInvoiceDelivery implements ResetInterface
{
    public const string ALREADY_DEPOSITED = 'einvoicing.send.already_deposited';

    /**
     * What each invoice's delivery gave in this request: issuing sends it
     * (SendIssuedInvoiceElectronicallyListener), then the button that issued
     * it asks for the flash to show. A failure is not tried twice.
     *
     * @var array<int, array{string, string}|null>
     */
    private array $outcomes = [];

    public function __construct(
        private readonly ElectronicInvoiceManagerInterface $electronicInvoiceManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function reset(): void
    {
        $this->outcomes = [];
    }

    /**
     * Whether the platform already has this invoice: emailing it again sends
     * nothing electronically.
     */
    public function wasAccepted(Invoice $invoice): bool
    {
        return $this->electronicInvoiceManager->wasAccepted($invoice);
    }

    /**
     * Whether sending this invoice would also send it electronically: what
     * the send confirmation tells the user before they confirm.
     */
    public function isEligible(Invoice $invoice): bool
    {
        return $this->electronicInvoiceManager->isEligible($invoice);
    }

    /**
     * @return array{string, string}|null the flash to show (type, message), null when not eligible
     */
    public function sendIfEligible(Invoice $invoice): ?array
    {
        $key = spl_object_id($invoice);

        if (array_key_exists($key, $this->outcomes)) {
            return $this->outcomes[$key];
        }

        return $this->outcomes[$key] = $this->send($invoice);
    }

    /**
     * @return array{string, string}|null
     */
    private function send(Invoice $invoice): ?array
    {
        if (! $this->electronicInvoiceManager->isEligible($invoice)) {
            return null;
        }

        // Emailed again, or sent again from the menu: the platform has it
        // already and nothing is deposited. Not "sent successfully", which
        // read as a second deposit (Rémi, 01/12/2026).
        if ($this->electronicInvoiceManager->wasAccepted($invoice)) {
            return [FlashResponse::FLASH_INFO, self::ALREADY_DEPOSITED];
        }

        try {
            $submission = $this->electronicInvoiceManager->send($invoice);
        } catch (LogicException $e) {
            $this->logger->error('Failed to send electronic invoice: ' . $e->getMessage(), ['exception' => $e]);

            return [FlashResponse::FLASH_ERROR, 'einvoicing.send.failed'];
        }

        if ($submission->isSuccess()) {
            return [FlashResponse::FLASH_SUCCESS, 'einvoicing.send.success'];
        }

        return [
            FlashResponse::FLASH_ERROR,
            $submission->getMessage() === ElectronicInvoiceManager::ONLY_DISBURSEMENTS ? ElectronicInvoiceManager::ONLY_DISBURSEMENTS : 'einvoicing.send.failed',
        ];
    }
}
