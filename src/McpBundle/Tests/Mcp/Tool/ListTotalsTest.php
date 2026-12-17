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

namespace Augias\McpBundle\Tests\Mcp\Tool;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Discount;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Mcp\InvoiceReadTools;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\McpBundle\Mcp\Tool\ResourceQueryTools;
use Augias\McpBundle\Security\McpOAuthAuthenticator;
use Augias\McpBundle\Security\McpScope;
use Augias\McpBundle\Tests\Functional\SignsInMember;
use Brick\Math\BigInteger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class ListTotalsTest extends KernelTestCase
{
    use EnsureApplicationInstalled;
    use SignsInMember;

    /**
     * The number and the sums are of the whole list, by currency: the limit
     * is on the rows only.
     */
    public function testTheTotalsAreThoseOfTheWholeList(): void
    {
        $request = new Request();
        $request->attributes->set(McpOAuthAuthenticator::ATTR_SCOPES, McpScope::values());
        self::getContainer()->get(RequestStack::class)->push($request);
        $this->signInMember();

        $euros = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'archived' => null]);
        $dollars = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD', 'archived' => null]);
        $invoice = ['company' => $this->company, 'status' => InvoiceStatus::Pending, 'archived' => null, 'discount' => new Discount()];
        InvoiceFactory::createMany(3, static fn (): array => [...$invoice, 'client' => $euros, 'lines' => [self::line(10000)]]);
        InvoiceFactory::createOne([...$invoice, 'client' => $dollars, 'lines' => [self::line(700)]]);
        InvoiceFactory::createOne([...$invoice, 'client' => $euros, 'status' => InvoiceStatus::Draft, 'lines' => [self::line(99900)]]);

        $expected = [
            ['currency' => 'EUR', 'documents' => 3, 'total' => '30000', 'balance' => '30000'],
            ['currency' => 'USD', 'documents' => 1, 'total' => '700', 'balance' => '700'],
        ];

        $list = self::getContainer()->get(InvoiceReadTools::class)->listInvoicesByStatus('pending', limit: 2);
        self::assertCount(2, $list['results']);
        self::assertSame(2, $list['count']);
        self::assertSame(4, $list['total']);
        self::assertSame($expected, $list['totals']);

        $resource = self::getContainer()->get(ResourceQueryTools::class)->listResource('invoice', ['status' => 'pending'], items_per_page: 1, order_by: 'created');
        self::assertSame(4, $resource['total']);
        self::assertSame($expected, $resource['totals']);
    }

    private static function line(int $price): Line
    {
        return new Line()->setDescription('Mission')->setPrice(BigInteger::of($price))->setQty(1)->setTotal(BigInteger::of($price));
    }
}
