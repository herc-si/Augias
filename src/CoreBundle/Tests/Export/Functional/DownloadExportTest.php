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

namespace Augias\CoreBundle\Tests\Export\Functional;

use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\ExportJob;
use Augias\CoreBundle\Export\Action\DownloadExport;
use Augias\CoreBundle\Export\Enum\ExportFormat;
use Augias\CoreBundle\Export\ExportStorage;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use function dirname;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function serialize;

#[CoversClass(DownloadExport::class)]
final class DownloadExportTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    public function testTheOneWhoAskedDownloadsTheArchive(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $client->loginUser($user);

        $this->downloads($client, $user);
    }

    /**
     * Back after the session expired (24 minutes idle), signed in again by the
     * remember-me cookie: the archive downloads all the same. It used to send
     * to the sign-in page, which read as being signed out (Rémi, 09/12/2026).
     */
    public function testSignedInAgainByRememberMeItStillDownloads(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->disableReboot();

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $client->loginUser($user);
        $client->request('GET', '/profile/exports');
        $token = new RememberMeToken($user, 'main');
        self::getContainer()->get('security.untracked_token_storage')->setToken($token);
        $session = $client->getRequest()->getSession();
        $session->set('_security_main', serialize($token));
        $session->save();

        $this->downloads($client, $user);
    }

    private function downloads(KernelBrowser $client, User $user): void
    {
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $company = $entityManager->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);

        $job = new ExportJob($user->getId(), ExportFormat::Json)->setCompany($company);
        $entityManager->persist($job);
        $entityManager->flush();

        $storage = self::getContainer()->get(ExportStorage::class);
        $relative = $storage->relativePathFor($job);
        $absolute = $storage->absolute($relative);
        if (! is_dir(dirname($absolute))) {
            mkdir(dirname($absolute), 0o777, true);
        }
        file_put_contents($absolute, 'PK');
        $job->markCompleted($relative, 2);
        $entityManager->flush();

        $client->request('GET', '/profile/exports');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/profile/exports/' . $job->getId()->toBase58() . '/download');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
    }
}
