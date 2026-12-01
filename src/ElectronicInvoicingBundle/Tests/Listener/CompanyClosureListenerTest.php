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

namespace Augias\ElectronicInvoicingBundle\Tests\Listener;

use Augias\CoreBundle\Company\ClosureReason;
use Augias\CoreBundle\Company\ClosureWarning;
use Augias\CoreBundle\Company\Event\CompanyClosureDue;
use Augias\CoreBundle\Company\Event\CompanyClosureScheduled;
use Augias\CoreBundle\Company\Event\CompanyPurging;
use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\ElectronicInvoicingBundle\Entity\SuperPdpAuthorization;
use Augias\ElectronicInvoicingBundle\Listener\CompanyClosureListener;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpAccessTokens;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpApplication;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpClient;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\TokenCipher;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Twig\Environment;
use Zenstruck\Mailer\Test\InteractsWithMailer;
use function parse_str;

/**
 * A closing company and its SUPER PDP account (Rémi, 01/12/2026): told what
 * becomes of it, what arrived after the archive counted, the connection
 * revoked before the company goes.
 */
#[CoversClass(CompanyClosureListener::class)]
final class CompanyClosureListenerTest extends KernelTestCase
{
    use EnsureApplicationInstalled;
    use InteractsWithMailer;

    public function testTheOwnersAreToldWhatBecomesOfTheirAccount(): void
    {
        $this->owner('owner@closing.test');
        $this->connect();
        $this->company->scheduleClosure(new DateTimeImmutable('+30 days'));

        $this->listener()->onScheduled(new CompanyClosureScheduled($this->company, ClosureReason::Requested));

        $this->mailer()->sentEmails()->assertCount(1);
        $this->mailer()->sentEmails()->first()
            ->assertTo('owner@closing.test')
            ->assertContains('support@superpdp.tech')
            ->assertContains('portability');
    }

    public function testACompanyWithoutSuperPdpIsToldNothing(): void
    {
        $this->owner('owner@closing.test');

        $this->listener()->onScheduled(new CompanyClosureScheduled($this->company, ClosureReason::Requested));

        $this->mailer()->assertNoEmailSent();
    }

    public function testTheClosureDialogTellsOfTheAccountOnlyWhenConnected(): void
    {
        self::assertNull($this->listener()->warningFor($this->company));

        $this->connect();

        self::assertSame('@AugiasElectronicInvoicing/Closure/_warning.html.twig', $this->listener()->warningFor($this->company)['template'] ?? null);
        // On the cancellation page too, worded for a deletion ninety days after.
        self::assertSame(['occasion' => ClosureWarning::SUBSCRIPTION_END], $this->listener()->warningFor($this->company, ClosureWarning::SUBSCRIPTION_END)['context'] ?? null);

        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);
        self::assertStringContainsString('ninety days after the subscription ends', $twig->render('@AugiasElectronicInvoicing/Closure/_warning.html.twig', ['occasion' => ClosureWarning::SUBSCRIPTION_END]));
    }

    public function testWhatArrivedAfterTheArchiveCountsAsNew(): void
    {
        $receipt = new ElectronicInvoiceReceipt();
        $receipt->setCompany($this->company)
            ->setProvider('test_provider')
            ->setExternalReference('ext-1')
            ->setInvoiceNumber('F-1')
            ->setSellerName('Supplier')
            ->setIssueDate(new DateTimeImmutable('2026-11-20'))
            ->setTotalAmount(BigInteger::of(12_000))
            ->setCurrencyCode('EUR');
        $this->em()->persist($receipt);
        $this->em()->flush();

        $before = new CompanyClosureDue($this->company, new DateTimeImmutable('-1 day'));
        $this->listener()->onDue($before);
        self::assertTrue($before->hasSomethingNew());

        $after = new CompanyClosureDue($this->company, new DateTimeImmutable('+1 day'));
        $this->listener()->onDue($after);
        self::assertFalse($after->hasSomethingNew());
    }

    public function testTheConnectionIsRevokedBeforeTheCompanyGoes(): void
    {
        $calls = [];
        self::getContainer()->set(SuperPdpApplication::class, new SuperPdpApplication('app-id', 'app-secret'));
        self::getContainer()->set(SuperPdpClient::class, new SuperPdpClient(new MockHttpClient(static function (string $method, string $url, array $options) use (&$calls): MockResponse {
            $body = [];
            parse_str((string) ($options['body'] ?? ''), $body);
            $calls[] = [$method, $url, $body['token'] ?? null];

            return new MockResponse('');
        })));
        $this->connect();

        $this->listener()->onPurging(new CompanyPurging($this->company));

        // The session ended, as SUPER PDP advises, then the refresh token revoked.
        self::assertCount(2, $calls);
        self::assertSame('DELETE', $calls[0][0]);
        self::assertStringEndsWith('/v1.beta/oauth2_sessions/me', (string) $calls[0][1]);
        self::assertSame('POST', $calls[1][0]);
        self::assertStringEndsWith('/oauth2/revoke', (string) $calls[1][1]);
        self::assertSame('stored-refresh', $calls[1][2]);
    }

    private function connect(): void
    {
        $cipher = self::getContainer()->get(TokenCipher::class);
        self::assertInstanceOf(TokenCipher::class, $cipher);

        $authorization = new SuperPdpAuthorization(
            $cipher->encrypt('stored-refresh'),
            $cipher->encrypt('stored-access'),
            new DateTimeImmutable('+30 minutes'),
            new DateTimeImmutable('-1 month'),
        );
        $authorization->setCompany($this->company);
        $this->em()->persist($authorization);
        $this->em()->flush();

        $setting = new ElectronicInvoiceProviderSetting();
        $setting->setCompany($this->company);
        $setting->setName('SUPER PDP')->setProvider('super_pdp')
            ->setSettings([SuperPdpAccessTokens::AUTHORIZATION => (string) $authorization->getId()])
            ->setActive(true);
        $this->em()->persist($setting);
        $this->em()->flush();
    }

    private function owner(string $email): void
    {
        $user = UserFactory::createOne(['email' => $email, 'companies' => []]);
        $user = $this->em()->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);
        $company = $this->em()->find(Company::class, $this->company->getId());
        self::assertInstanceOf(Company::class, $company);
        $user->addCompany($company, CompanyRole::Owner);
        $this->em()->flush();
        $this->em()->refresh($company);
        $this->company = $company;
    }

    private function listener(): CompanyClosureListener
    {
        $listener = self::getContainer()->get(CompanyClosureListener::class);
        self::assertInstanceOf(CompanyClosureListener::class, $listener);

        return $listener;
    }

    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
