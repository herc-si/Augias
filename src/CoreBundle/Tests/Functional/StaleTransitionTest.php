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

namespace Augias\CoreBundle\Tests\Functional;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Response\ActionUnavailableResponse;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Enum\RecurringInvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\CreditNoteFactory;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\InvoiceBundle\Test\Factory\RecurringInvoiceFactory;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

/**
 * A button clicked twice, or left on a page opened before the document moved
 * on: the document's page says where it stands. It was an error page, and an
 * alert to whoever runs the service (25/12/2026).
 */
#[CoversClass(ActionUnavailableResponse::class)]
#[Group('functional')]
final class StaleTransitionTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    public function testAnActionNoLongerPossibleLeadsBackToTheDocument(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'isSupplier' => true, 'currencyCode' => 'EUR']);
        $of = ['company' => $this->company, 'client' => $client];

        $bill = new Bill();
        $bill->setCompany($this->company)->setSupplier($client)->setStatus(BillStatus::Pending)->setTotalAmount(BigInteger::of(1000))->setCurrencyCode('EUR');
        $this->em->persist($bill);
        $this->em->flush();

        $invoice = InvoiceFactory::createOne([...$of, 'status' => InvoiceStatus::Paid]);
        $recurring = RecurringInvoiceFactory::createOne([...$of, 'status' => RecurringInvoiceStatus::Cancelled]);
        $creditNote = CreditNoteFactory::createOne([...$of, 'status' => CreditNoteStatus::Issued]);
        $quote = QuoteFactory::createOne([...$of, 'status' => QuoteStatus::Accepted]);

        $browser = $this->browser()->actingAs(UserFactory::createOne(['companies' => [$this->company]]));

        foreach ([
            '/bills/action/confirm/' . $bill->getId() => '/bills/view/' . $bill->getId(),
            '/invoices/action/accept/' . $invoice->getId() => '/invoices/view/' . $invoice->getId(),
            '/invoices/recurring-action/pause/' . $recurring->getId() => '/invoices/recurring/view/' . $recurring->getId(),
            '/invoices/credit-notes/action/issue/' . $creditNote->getId() => '/invoices/credit-notes/view/' . $creditNote->getId(),
            '/quotes/action/accept/' . $quote->getId() => '/quotes/view/' . $quote->getId(),
        ] as $action => $page) {
            $browser->visit($action)
                ->assertSuccessful()
                ->assertOn($page)
                ->assertSee('This action is no longer possible');
        }
    }
}
