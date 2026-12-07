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

use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Command\SendSignupRemindersCommand;
use Augias\SaasBundle\Onboarding\SignupReminders;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\UserSettingType;
use Augias\UserBundle\Repository\UserSettingRepository;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Mime\Email;
use function array_map;
use function html_entity_decode;
use function preg_match;

#[CoversClass(SignupReminders::class)]
#[CoversClass(SendSignupRemindersCommand::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class SignupRemindersTest extends WebTestCase
{
    use DoctrineTestTrait;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testAnUnverifiedAddressIsRemindedOnceWithALinkThatWorks(): void
    {
        $user = $this->user('late@example.test', '-25 hours', verified: false);
        $this->user('fresh@example.test', '-2 hours', verified: false);
        $this->user('old@example.test', '-30 days', verified: false);

        $emails = $this->remind();
        self::assertSame(['late@example.test'], array_map($this->recipient(...), $emails));

        self::assertSame(1, preg_match('#href="([^"]*/verify\?[^"]*)"#', (string) $emails[0]->getHtmlBody(), $match));
        $link = html_entity_decode($match[1]);
        self::assertStringContainsString($link, (string) $emails[0]->getTextBody());

        self::assertSame([], $this->remind(), 'A second run reminds nobody again.');

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request('GET', $link);

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();
        self::assertTrue($em->find(User::class, $user->getId())?->isVerified());
    }

    public function testASetupLeftHalfWayIsRemindedOnce(): void
    {
        $this->start($this->user('halfway@example.test', '-3 days'));
        $this->start($this->user('yesterday@example.test', '-1 day'));
        $finished = $this->user('finished@example.test', '-3 days');
        $this->start($finished);
        $this->settings()->saveSetting($finished, UserSettingType::OnboardComplete, 'true');
        $this->settings()->saveSetting($finished, UserSettingType::PhoneInstallSentAt, '2026-01-01T00:00:00+00:00');
        $this->user('invited@example.test', '-3 days');

        $emails = $this->remind();

        self::assertSame(['halfway@example.test'], array_map($this->recipient(...), $emails));
        self::assertStringContainsString('/onboarding', (string) $emails[0]->getTextBody());
        self::assertSame([], $this->remind());
    }

    public function testAFinishedSetupIsToldOnceHowToInstallOnAPhone(): void
    {
        foreach (['done@example.test' => '-1 hour', 'old@example.test' => '-30 days'] as $email => $created) {
            $user = $this->user($email, $created);
            $this->start($user);
            $this->settings()->saveSetting($user, UserSettingType::OnboardComplete, 'true');
        }

        $dismissed = $this->user('dismissed@example.test', '-1 hour');
        $this->start($dismissed);
        $this->settings()->saveSetting($dismissed, UserSettingType::OnboardComplete, 'dismissed');
        $this->start($this->user('underway@example.test', '-1 hour'));
        $this->user('invited@example.test', '-1 hour');

        $emails = $this->remind();

        self::assertSame(['done@example.test'], array_map($this->recipient(...), $emails));
        self::assertStringContainsString('Safari', (string) $emails[0]->getHtmlBody());
        self::assertStringNotContainsString('onboarding.install_phone', $emails[0]->getSubject() . $emails[0]->getHtmlBody() . $emails[0]->getTextBody());
        self::assertStringNotContainsString('<b>', (string) $emails[0]->getTextBody());
        self::assertSame([], $this->remind());
    }

    /**
     * @return list<Email> what this run sent
     */
    private function remind(): array
    {
        $before = count(self::getMailerMessages());

        // Through the application: the platform's commands get their IO from its events.
        $application = new Application(self::bootedKernel());
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'augias:saas:send-signup-reminders']);
        $tester->assertCommandIsSuccessful($tester->getDisplay());

        $sent = [];
        foreach (array_slice(self::getMailerMessages(), $before) as $message) {
            self::assertInstanceOf(Email::class, $message);
            $sent[] = $message;
        }

        return $sent;
    }

    private static function bootedKernel(): KernelInterface
    {
        self::assertNotNull(self::$kernel);

        return self::$kernel;
    }

    private function recipient(Email $email): string
    {
        return $email->getTo()[0]->getAddress();
    }

    private function start(User $user): void
    {
        $this->settings()->saveSetting($user, UserSettingType::OnboardingStartedAt, '2026-01-01 00:00:00');
    }

    private function settings(): UserSettingRepository
    {
        return self::getContainer()->get(UserSettingRepository::class);
    }

    private function user(string $email, string $created, bool $verified = true): User
    {
        $user = UserFactory::createOne(['companies' => [], 'email' => $email, 'verified' => $verified, 'created' => new DateTimeImmutable($created)]);
        $user = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
