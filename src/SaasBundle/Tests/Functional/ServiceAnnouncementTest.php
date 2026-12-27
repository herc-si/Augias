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

namespace Augias\SaasBundle\Tests\Functional;

use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\SaasBundle\Announcement\AnnouncementKind;
use Augias\SaasBundle\Announcement\AnnouncementMailer;
use Augias\SaasBundle\Announcement\ServiceAnnouncements;
use Augias\SaasBundle\Entity\ServiceAnnouncement;
use Augias\SaasBundle\Entity\ServiceAnnouncementDelivery;
use Augias\SaasBundle\EventSubscriber\AnnouncementBannerListener;
use Augias\SaasBundle\Message\SendAnnouncementEmail;
use Augias\SaasBundle\MessageHandler\SendAnnouncementEmailHandler;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Ulid;
use Zenstruck\Browser\Test\HasBrowser;
use function array_map;
use function array_slice;
use function count;

#[CoversClass(ServiceAnnouncements::class)]
#[CoversClass(AnnouncementMailer::class)]
#[CoversClass(AnnouncementBannerListener::class)]
#[CoversClass(SendAnnouncementEmailHandler::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class ServiceAnnouncementTest extends WebTestCase
{
    use HasBrowser;
    use DoctrineTestTrait;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testOwnersAndAdministratorsAreWrittenToOnceEach(): void
    {
        $shop = $this->company('Shop');
        $garage = $this->company('Garage');
        $this->member('owner@example.test', [[$shop, CompanyRole::Owner], [$garage, CompanyRole::Admin]]);
        $this->member('admin@example.test', [[$garage, CompanyRole::Admin]]);
        $this->member('billing@example.test', [[$shop, CompanyRole::Billing]]);
        $this->member('accountant@example.test', [[$shop, CompanyRole::Accountant]]);
        $this->member('unverified@example.test', [[$shop, CompanyRole::Owner]], verified: false);
        $this->member('disabled@example.test', [[$shop, CompanyRole::Owner]], enabled: false);
        $this->member('alone@example.test', []);

        $announcement = $this->maintenance('+5 days', email: true);
        self::assertSame(2, $this->service()->publish($announcement));

        $emails = $this->consume();
        self::assertSame(['admin@example.test', 'owner@example.test'], array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $emails));
        self::assertSame('Planned maintenance: Database upgrade', $emails[0]->getSubject());
        self::assertStringContainsString('Paris time', (string) $emails[0]->getTextBody());
        self::assertStringContainsString("Save your work & don't panic.", (string) $emails[0]->getTextBody());
        self::assertStringContainsString('Save your work &amp; don', (string) $emails[0]->getHtmlBody());
        self::assertSame([], $emails[0]->getReplyTo());
    }

    public function testTheSameFormSentTwiceWritesOnce(): void
    {
        $this->member('owner@example.test', [[$this->company('Shop'), CompanyRole::Owner]]);
        $id = new Ulid();

        self::assertSame(1, $this->service()->publish($this->maintenance('+5 days', email: true, id: $id)));
        self::assertSame(0, $this->service()->publish($this->maintenance('+5 days', email: true, id: $id)));
        self::assertCount(1, $this->consume());
        self::assertSame(1, $this->manager()->getRepository(ServiceAnnouncement::class)->count([]));
    }

    public function testAMessageHandledTwiceSendsOnce(): void
    {
        $this->member('owner@example.test', [[$this->company('Shop'), CompanyRole::Owner]]);
        $this->service()->publish($this->maintenance('+5 days', email: true));

        self::assertCount(1, $this->consume());
        self::assertCount(0, $this->consume());
    }

    public function testClosingWritesToThoseWhoWereToldAndNobodyElse(): void
    {
        $shop = $this->company('Shop');
        $this->member('owner@example.test', [[$shop, CompanyRole::Owner]]);
        $announcement = $this->incident(email: true);
        $this->service()->publish($announcement);
        $this->consume();
        $this->member('newcomer@example.test', [[$shop, CompanyRole::Admin]]);

        self::assertSame(1, $this->service()->close($announcement, 'op@example.test', 'All back to normal.'));
        self::assertSame(0, $this->service()->close($announcement, 'op@example.test', 'Again.'));

        $emails = array_slice($this->consume(), -1);
        self::assertSame('owner@example.test', $emails[0]->getTo()[0]->getAddress());
        self::assertSame('Incident resolved: Slow pages', $emails[0]->getSubject());
        self::assertStringContainsString('All back to normal.', (string) $emails[0]->getTextBody());
    }

    public function testAnInformationIsAnEmailAndNothingElse(): void
    {
        $shop = $this->company('Shop');
        $owner = $this->member('owner@example.test', [[$shop, CompanyRole::Owner]]);
        // Left unticked: without the e-mail nobody would hear of it.
        $announcement = $this->service()->draft(new Ulid(), AnnouncementKind::Information, 'Our terms change', 'From 1 February.', null, null, false, 'op@example.test');

        self::assertSame(1, $this->service()->publish($announcement));

        $emails = $this->consume();
        self::assertCount(1, $emails);
        self::assertSame('Our terms change', $emails[0]->getSubject());
        self::assertStringContainsString('From 1 February.', (string) $emails[0]->getTextBody());
        self::assertStringNotContainsString('Paris time', (string) $emails[0]->getTextBody());

        self::assertFalse($announcement->isOpen(new DateTimeImmutable()));
        self::assertSame(0, $this->service()->close($announcement, 'op@example.test', 'Over.'));
        self::assertNull($announcement->getClosedAt());

        $this->browser()
            ->actingAs($owner)
            ->visit('/dashboard')
            ->assertSuccessful()
            ->assertNotSee('Our terms change');
    }

    public function testOnlyWhatFailedIsSentAgain(): void
    {
        $shop = $this->company('Shop');
        $this->member('a@example.test', [[$shop, CompanyRole::Owner]]);
        $this->member('b@example.test', [[$shop, CompanyRole::Admin]]);
        $announcement = $this->incident(email: true);
        $this->service()->publish($announcement);
        $deliveries = $this->manager()->getRepository(ServiceAnnouncementDelivery::class)->findAll();
        $deliveries[0]->markSent(new DateTimeImmutable());
        $deliveries[1]->markFailed(new DateTimeImmutable());
        $this->manager()->flush();

        self::assertSame(1, $this->service()->retry($announcement));
        self::assertNull($deliveries[1]->getFailedAt());
        self::assertSame(0, $this->service()->retry($announcement));
    }

    public function testATimeTypedInParisIsKeptAsThatMoment(): void
    {
        $typed = new DateTimeImmutable('2030-01-15 22:00', new DateTimeZone('Europe/Paris'));
        $announcement = $this->service()->draft(new Ulid(), AnnouncementKind::Maintenance, 'T', 'M', $typed, $typed->modify('+1 hour'), false, 'op@example.test');
        $this->service()->publish($announcement);
        $this->manager()->clear();

        $saved = $this->manager()->find(ServiceAnnouncement::class, $announcement->getId());
        self::assertInstanceOf(ServiceAnnouncement::class, $saved);
        self::assertSame($typed->getTimestamp(), $saved->getStartsAt()->getTimestamp());
        self::assertSame($typed->modify('-2 days')->getTimestamp(), $saved->getShownFrom()->getTimestamp());
    }

    public function testEveryMemberSeesTheBannerWhileItMatters(): void
    {
        $shop = $this->company('Shop');
        $member = $this->member('billing@example.test', [[$shop, CompanyRole::Billing]]);

        $this->service()->publish($this->maintenance('+5 days', email: false, title: 'Too early'));
        $this->service()->publish($this->maintenance('-1 day', email: false, title: 'Already over'));
        $this->service()->publish($this->maintenance('+1 day', email: false, title: 'Coming up'));
        $incident = $this->service()->draft(new Ulid(), AnnouncementKind::Incident, 'Slow <b>pages</b>', 'Costs $1 and \\0', null, null, false, 'op@example.test');
        $this->service()->publish($incident);
        $closed = $this->incident(email: false, title: 'Closed');
        $this->service()->publish($closed);
        $this->service()->close($closed, 'op@example.test', null);

        $this->browser()
            ->actingAs($member)
            ->visit('/dashboard')
            ->assertSuccessful()
            ->assertSee('Coming up')
            ->assertSee('Slow <b>pages</b>')
            ->assertSee('Costs $1 and \\0')
            ->assertNotSee('Too early')
            ->assertNotSee('Already over')
            ->assertNotSee('Closed');
    }

    public function testACustomersOwnCustomersDoNotSeeIt(): void
    {
        $shop = $this->company('Shop');
        // The public pages of a company without a confirmed owner are closed.
        $this->member('owner@example.test', [[$shop, CompanyRole::Owner]]);
        // Named: the factory draws the client's company at random.
        $client = ClientFactory::createOne(['company' => $shop]);
        $invoice = InvoiceFactory::createOne(['company' => $shop, 'client' => $client, 'status' => InvoiceStatus::Pending]);
        $this->service()->publish($this->incident(email: false));

        $this->browser()
            ->visit('/view/invoice/' . $invoice->getUuid()->toString())
            ->assertSuccessful()
            ->assertNotSee('Slow pages');
    }

    /**
     * @return list<Email> what handling the queue sent
     */
    private function consume(): array
    {
        $before = count(self::getMailerMessages());
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        // Only the SaaS kernel has it; PHPStan reads the self-hosted container.
        // @phpstan-ignore symfonyContainer.serviceNotFound
        $handler = self::getContainer()->get(SendAnnouncementEmailHandler::class);

        // Left in the queue on purpose: a message may come round again.
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();

            if ($message instanceof SendAnnouncementEmail) {
                $handler($message);
            }
        }

        $sent = [];
        foreach (array_slice(self::getMailerMessages(), $before) as $message) {
            self::assertInstanceOf(Email::class, $message);
            $sent[] = $message;
        }

        return $sent;
    }

    private function maintenance(string $start, bool $email, ?Ulid $id = null, string $title = 'Database upgrade'): ServiceAnnouncement
    {
        $start = new DateTimeImmutable($start);

        return $this->service()->draft($id ?? new Ulid(), AnnouncementKind::Maintenance, $title, "Save your work & don't panic.", $start, $start->modify('+30 minutes'), $email, 'op@example.test');
    }

    private function incident(bool $email, string $title = 'Slow pages'): ServiceAnnouncement
    {
        return $this->service()->draft(new Ulid(), AnnouncementKind::Incident, $title, 'We are looking into it.', null, null, $email, 'op@example.test');
    }

    private function service(): ServiceAnnouncements
    {
        // @phpstan-ignore symfonyContainer.serviceNotFound
        return self::getContainer()->get(ServiceAnnouncements::class);
    }

    private function manager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function company(string $name): Company
    {
        $company = CompanyFactory::createOne(['name' => $name]);
        self::assertInstanceOf(Company::class, $company);

        $plan = new Plan()->setName('Solo')->setPlanId('solo-' . new Ulid()->toBase32())->setPrice(900);
        $this->em->persist($plan);
        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription
            ->setPlan($plan)
            ->setStatus(SubscriptionStatus::ACTIVE)
            ->setStartDate(new DateTimeImmutable('-1 month'))
            ->setEndDate(new DateTimeImmutable('+1 month'));
        $this->em->persist($subscription);
        $this->em->flush();

        return $company;
    }

    /**
     * @param list<array{Company, CompanyRole}> $companies
     */
    private function member(string $email, array $companies, bool $verified = true, bool $enabled = true): User
    {
        $user = UserFactory::createOne(['companies' => [], 'email' => $email, 'verified' => $verified, 'enabled' => $enabled]);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        foreach ($companies as [$company, $role]) {
            $managed = $this->em->find(Company::class, $company->getId());
            self::assertInstanceOf(Company::class, $managed);
            $user->addCompany($managed, $role);
        }

        $this->em->flush();

        return $user;
    }
}
