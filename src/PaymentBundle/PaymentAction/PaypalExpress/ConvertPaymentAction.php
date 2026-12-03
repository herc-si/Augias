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

namespace Augias\PaymentBundle\PaymentAction\PaypalExpress;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Override;
use Payum\Core\Request\Convert;
use Payum\Paypal\ExpressCheckout\Nvp\Action\ConvertPaymentAction as PayumConvertPaymentAction;
use Symfony\Contracts\Translation\TranslatorInterface;
use function is_array;
use function sprintf;
use function substr;

/**
 * What PayPal is asked for, on top of Payum's amount and currency:
 *
 * - the invoice number, made unique per payment: PayPal refuses a second
 *   payment under an invoice number it has seen ("block duplicate invoice
 *   IDs", on by default), and Payum sent the invoice's internal id, the same
 *   for every payment on it, partial or after a cancelled attempt;
 * - a description the client and the company read in PayPal, where Payum
 *   sent an empty one;
 * - a card form for a client without a PayPal account (SOLUTIONTYPE Sole,
 *   LANDINGPAGE Billing), which PayPal also charges less for (03/12/2026).
 *
 * @see \Augias\PaymentBundle\Tests\PaymentAction\PaypalExpress\ConvertPaymentActionTest
 */
final class ConvertPaymentAction extends PayumConvertPaymentAction
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param Convert $request
     */
    #[Override]
    public function execute($request): void
    {
        parent::execute($request);

        $payment = $request->getSource();
        $details = $request->getResult();

        if (! $payment instanceof Payment || ! is_array($details)) {
            return;
        }

        $invoice = $payment->getInvoice();
        $label = $invoice instanceof Invoice
            ? $this->translator->trans('payment.online.line_item', ['%number%' => $invoice->getInvoiceId()])
            : $this->translator->trans('payment.online.line_item_without_invoice');

        unset($details['INVNUM']);
        // PayPal takes 127 characters here.
        $details['PAYMENTREQUEST_0_INVNUM'] = substr(sprintf('%s-%s', $invoice?->getInvoiceId() ?: 'AUGIAS', (string) $payment->getId()), 0, 127);
        $details['PAYMENTREQUEST_0_DESC'] = substr($label, 0, 127);
        $details['SOLUTIONTYPE'] = 'Sole';
        $details['LANDINGPAGE'] = 'Billing';

        $request->setResult($details);
    }
}
