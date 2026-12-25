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

namespace Augias\SupplierBundle\Tests\DataGrid;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SupplierBundle\DataGrid\SupplierGrid;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Browser\Test\HasBrowser;

#[CoversClass(SupplierGrid::class)]
#[Group('functional')]
final class SupplierGridTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    /**
     * It showed the balance of the sales made to a supplier: nothing owed,
     * whatever was left to pay them.
     */
    public function testEachSupplierShowsWhatIsLeftToPayThem(): void
    {
        foreach (['Owed Ltd' => [35004, BillStatus::Pending], 'Paid Ltd' => [20000, BillStatus::Paid]] as $name => [$amount, $status]) {
            $supplier = ClientFactory::createOne(['company' => $this->company, 'name' => $name, 'isClient' => false, 'isSupplier' => true]);
            $bill = new Bill();
            $bill->setCompany($this->company)->setSupplier($supplier)->setStatus($status)->setTotalAmount(BigInteger::of($amount))->setCurrencyCode('EUR');
            $this->em->persist($bill);
        }

        $this->em->flush();

        $this->browser()
            ->actingAs(UserFactory::createOne(['companies' => [$this->company]]))
            ->visit('/suppliers/')
            ->assertSuccessful()
            ->assertSee('Left to pay')
            ->assertSee('350.04')
            ->assertNotSee('200.00')
            ->assertNotSee('Outstanding Balance');
    }
}
