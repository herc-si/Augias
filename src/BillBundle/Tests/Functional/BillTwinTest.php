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

namespace Augias\BillBundle\Tests\Functional;

use Augias\BillBundle\Repository\BillRepository;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The same invoice typed in twice is saved, and its page says so.
 */
#[CoversClass(BillRepository::class)]
#[Group('functional')]
final class BillTwinTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    public function testTheSecondOneLinksToTheFirst(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();
        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $client->loginUser($user);

        $first = $this->enter($client, 'Papeterie', 'P-1');
        self::assertSelectorNotExists('.alert-warning');

        $this->enter($client, 'Papeterie', 'P-2');
        self::assertSelectorNotExists('.alert-warning');

        $this->enter($client, 'Autre', 'P-1');
        self::assertSelectorNotExists('.alert-warning');

        // Typed as a new supplier again, in another case.
        $this->enter($client, 'PAPETERIE', 'p-1');
        self::assertSelectorExists('.alert-warning a[href="' . $first . '"]');
    }

    private function enter(KernelBrowser $client, string $supplier, string $number): string
    {
        $form = $client->request('GET', '/bills/add')->filter('form[name="bill"]')->form();
        $form['bill[newSupplierName]'] = $supplier;
        $form['bill[billNumber]'] = $number;
        $form['bill[totalAmount]'] = '12';
        $client->submit($form);
        $client->followRedirect();
        self::assertResponseIsSuccessful();

        return $client->getRequest()->getPathInfo();
    }
}
