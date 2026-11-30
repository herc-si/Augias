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

/**
 * Sends an invoice that has just been sent by email through the electronic
 * invoicing platform too, whichever button sent it: the Send action on the
 * invoice page, or "Save and send" on the invoice form.
 *
 * Electronic invoicing only applies to eligible clients (setting enabled, an
 * active provider, client has a SIRET or a SIREN); sending an invoice to anyone
 * else is unaffected. A failure must not undo the invoice having been issued
 * and emailed, so it only comes back as a flash to show next to the others.
 *
 * @see \Augias\InvoiceBundle\Tests\Action\Transition\SendTest
 * @see \Augias\InvoiceBundle\Tests\Twig\Components\CreateInvoiceTest::testSaveSendAlsoSendsTheElectronicInvoice()
 */
final readonly class ElectronicInvoiceDelivery
{
    public function __construct(
        private ElectronicInvoiceManagerInterface $electronicInvoiceManager,
        private LoggerInterface $logger,
    ) {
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
        if (! $this->electronicInvoiceManager->isEligible($invoice)) {
            return null;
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
