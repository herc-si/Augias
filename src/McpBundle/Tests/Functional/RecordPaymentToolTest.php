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

namespace Augias\McpBundle\Tests\Functional;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Mcp\InvoiceWriteTools;
use Augias\McpBundle\Security\McpOAuthAuthenticator;
use Augias\McpBundle\Security\McpScope;
use Augias\PaymentBundle\Mcp\PaymentWriteTools;
use Augias\SettingsBundle\SystemConfig;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Ulid;

/**
 * A payment recorded by the assistant marks the invoice paid only once
 * nothing is owed: a part payment closed it, the rest still due, and the
 * rest could then no longer be recorded (test instance, 01/12/2026).
 */
#[Group('functional')]
final class RecordPaymentToolTest extends KernelTestCase
{
    use SignsInMember;
    use EnsureApplicationInstalled;

    public function testAPartPaymentLeavesTheRestDue(): void
    {
        $this->actAsAssistant();

        $currency = self::getContainer()->get(SystemConfig::class)->getCurrency()->getCode();
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => $currency]);

        $invoices = self::getContainer()->get(InvoiceWriteTools::class);
        $invoice = $invoices->createInvoice($client->getId()->toRfc4122(), [['description' => 'Mission', 'price' => 10600]]);
        $invoices->applyInvoiceTransition($invoice['id'], 'accept');

        $payments = self::getContainer()->get(PaymentWriteTools::class);

        $payments->recordPayment($invoice['id'], 5000, $currency);
        $saved = $this->invoice($invoice['id']);
        self::assertSame(InvoiceStatus::Pending, $saved->getStatus());
        self::assertSame('5600', (string) $saved->getBalance());

        $payments->recordPayment($invoice['id'], 5600, $currency);
        $saved = $this->invoice($invoice['id']);
        self::assertSame(InvoiceStatus::Paid, $saved->getStatus());
        self::assertSame('0', (string) $saved->getBalance());
    }

    private function invoice(string $id): Invoice
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $invoice = $entityManager->find(Invoice::class, Ulid::fromString($id));
        self::assertInstanceOf(Invoice::class, $invoice);
        $entityManager->refresh($invoice);

        return $invoice;
    }

    private function actAsAssistant(): void
    {
        $container = self::getContainer();

        $stack = $container->get(RequestStack::class);

        while ($stack->getMainRequest() instanceof Request) {
            $stack->pop();
        }

        $request = new Request();
        $request->attributes->set(McpOAuthAuthenticator::ATTR_SCOPES, [McpScope::Read->value, McpScope::Write->value]);
        $stack->push($request);

        $container->get(CompanySelector::class)->switchCompany($this->company->getId());
        $this->signInMember();
    }
}
