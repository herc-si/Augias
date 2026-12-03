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

namespace Augias\PaymentBundle\Tests\PaymentAction\PaypalExpress;

use Augias\InvoiceBundle\Entity\Invoice;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\PaymentAction\PaypalExpress\ConvertPaymentAction;
use Payum\Core\GatewayInterface;
use Payum\Core\Request\Convert;
use Payum\Core\Request\GetCurrency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

#[CoversClass(ConvertPaymentAction::class)]
final class ConvertPaymentActionTest extends TestCase
{
    public function testPaypalIsAskedForAUniqueNumberADescriptionAndACardForm(): void
    {
        $invoice = new Invoice();
        $invoice->setInvoiceId('FACT-7-2026');

        $payment = new Payment();
        $payment->setInvoice($invoice);
        $payment->setNumber('01ARZ3NDEKTSV4RRFFQ69G5FAV');
        $payment->setTotalAmount(12000);
        $payment->setCurrencyCode('EUR');
        $payment->setDescription('');

        $gateway = $this->createMock(GatewayInterface::class);
        $gateway->expects(self::once())->method('execute')->willReturnCallback(static function (GetCurrency $currency): void {
            $currency->exp = 2;
        });

        $action = new ConvertPaymentAction(new IdentityTranslator());
        $action->setGateway($gateway);
        $action->execute($request = new Convert($payment, 'array'));

        $details = $request->getResult();
        self::assertIsArray($details);
        self::assertArrayNotHasKey('INVNUM', $details);
        self::assertStringStartsWith('FACT-7-2026-', $details['PAYMENTREQUEST_0_INVNUM']);
        self::assertSame('payment.online.line_item', $details['PAYMENTREQUEST_0_DESC']);
        self::assertSame('Sole', $details['SOLUTIONTYPE']);
        self::assertSame('Billing', $details['LANDINGPAGE']);
        self::assertEquals(120, $details['PAYMENTREQUEST_0_AMT']);
        self::assertSame('EUR', $details['PAYMENTREQUEST_0_CURRENCYCODE']);
    }
}
