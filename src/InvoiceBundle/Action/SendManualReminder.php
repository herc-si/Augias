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

namespace Augias\InvoiceBundle\Action;

use Augias\CoreBundle\Contracts\EmailVerificationGateInterface;
use Augias\CoreBundle\Response\FlashResponse;
use Augias\InvoiceBundle\Email\ManualInvoiceReminderEmail;
use Augias\InvoiceBundle\Entity\Invoice;
use Generator;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * @see \Augias\InvoiceBundle\Tests\Action\SendManualReminderTest
 */
final class SendManualReminder extends AbstractController
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly RouterInterface $router,
        private readonly LoggerInterface $logger,
        private readonly EmailVerificationGateInterface $emailVerificationGate,
    ) {
    }

    public function __invoke(Request $request, Invoice $invoice): RedirectResponse
    {
        if (! $this->isCsrfTokenValid('send_manual_reminder', $request->request->get('_token'))) {
            return $this->createErrorResponse($invoice, 'invoice.manual_reminder.error.invalid_csrf');
        }

        if ($this->emailVerificationGate->isGated()) {
            $route = $this->router->generate('_invoices_view', ['id' => $invoice->getId()]);

            return new class($route) extends RedirectResponse implements FlashResponse {
                public function getFlash(): Generator
                {
                    yield FlashResponse::FLASH_ERROR => 'email_verification.flash.send_reminder';
                }
            };
        }

        // Its contacts, or its client's when it has none
        if (! $invoice->addressToRecipients()) {
            return $this->createErrorResponse($invoice, 'invoice.manual_reminder.error.no_contacts');
        }

        // Send manual reminder email
        try {
            $this->mailer->send(new ManualInvoiceReminderEmail($invoice));

            $this->logger->info('Manual reminder sent for invoice', [
                'invoice_id' => $invoice->getInvoiceId(),
                'company_id' => $invoice->getCompany()->getId()->toRfc4122(),
            ]);

            return $this->createSuccessResponse($invoice);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Failed to send manual reminder', [
                'invoice_id' => $invoice->getInvoiceId(),
                'company_id' => $invoice->getCompany()->getId()->toRfc4122(),
                'exception' => $e->getMessage(),
            ]);

            return $this->createErrorResponse($invoice, 'invoice.manual_reminder.error.send_failed');
        }
    }

    private function createSuccessResponse(Invoice $invoice): RedirectResponse
    {
        $route = $this->router->generate('_invoices_view', ['id' => $invoice->getId()]);

        return new class($route) extends RedirectResponse implements FlashResponse {
            public function getFlash(): Generator
            {
                yield FlashResponse::FLASH_SUCCESS => 'invoice.manual_reminder.success';
            }
        };
    }

    private function createErrorResponse(Invoice $invoice, string $messageKey): RedirectResponse
    {
        $route = $this->router->generate('_invoices_view', ['id' => $invoice->getId()]);

        return new class($route, $messageKey) extends RedirectResponse implements FlashResponse {
            public function __construct(
                string $url,
                private readonly string $messageKey,
            ) {
                parent::__construct($url);
            }

            public function getFlash(): Generator
            {
                yield FlashResponse::FLASH_ERROR => $this->messageKey;
            }
        };
    }
}
