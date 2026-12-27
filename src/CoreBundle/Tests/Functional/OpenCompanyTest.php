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

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Listener\OpenCompanyListener;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Two companies open in two tabs: what the first tab sends is never saved in
 * the company the second one opened (trial of 27/12/2026).
 */
#[CoversClass(OpenCompanyListener::class)]
#[Group('functional')]
final class OpenCompanyTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    public function testAPageSaysWhichCompanyItIsFor(): void
    {
        [$client, $first] = $this->twoCompanies();

        $crawler = $client->request('GET', '/clients/');

        self::assertResponseIsSuccessful();
        self::assertSame((string) $first->getId(), $crawler->filter('dialog[data-open-company]')->attr('data-open-company'));
    }

    public function testWhatIsSentForAnotherCompanyIsRefused(): void
    {
        [$client, $first, $second] = $this->twoCompanies();
        $record = ClientFactory::createOne(['company' => $second]);
        $id = (string) $record->getId();

        // The other tab.
        $client->request('GET', '/select-company/' . $second->getId());

        $client->request('POST', '/clients/delete/' . $id, [OpenCompanyListener::FIELD => (string) $first->getId()]);
        self::assertResponseStatusCodeSame(409);
        self::assertSelectorTextContains('.open-company-page', 'Nothing was saved');

        $client->request('POST', '/clients/delete/' . $id, server: ['HTTP_X_AUGIAS_COMPANY' => (string) $first->getId()]);
        self::assertResponseStatusCodeSame(409);
        self::assertResponseHeaderSame(OpenCompanyListener::HEADER, (string) $second->getId());
        self::assertSame('', $client->getResponse()->getContent());

        self::assertNotNull(self::getContainer()->get('doctrine')->getManager()->getRepository(Client::class)->find($id));
    }

    public function testTheCompanyOpenIsServed(): void
    {
        [$client, $first] = $this->twoCompanies();

        foreach ([(string) $first->getId(), 'not an id', ''] as $named) {
            $client->request('POST', '/nowhere', [OpenCompanyListener::FIELD => $named]);
            self::assertNotSame(409, $client->getResponse()->getStatusCode(), $named);
        }

        $client->request('POST', '/clients/add', [OpenCompanyListener::FIELD => (string) $first->getId()]);
        self::assertNotSame(409, $client->getResponse()->getStatusCode());
        self::assertFalse($client->getRequest()->request->has(OpenCompanyListener::FIELD));
    }

    /**
     * @return array{KernelBrowser, Company, Company}
     */
    private function twoCompanies(): array
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();

        $em = self::getContainer()->get('doctrine')->getManager();
        $user = $em->find(User::class, UserFactory::createOne(['companies' => []])->getId());
        $first = $em->find(Company::class, $this->company->getId());
        $second = $em->find(Company::class, CompanyFactory::createOne(['name' => 'Painter Co'])->getId());
        self::assertInstanceOf(User::class, $user);
        self::assertInstanceOf(Company::class, $first);
        self::assertInstanceOf(Company::class, $second);
        $user->addCompany($first, CompanyRole::Owner);
        $user->addCompany($second, CompanyRole::Owner);
        $em->flush();

        $client->loginUser($user);
        $client->request('GET', '/select-company/' . $first->getId());

        return [$client, $first, $second];
    }
}
