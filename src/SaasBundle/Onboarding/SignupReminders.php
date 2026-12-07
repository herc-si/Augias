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

namespace Augias\SaasBundle\Onboarding;

use Augias\SaasBundle\EventSubscriber\PlatformSenderListener;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Entity\UserSetting;
use Augias\UserBundle\Enum\UserSettingType;
use Augias\UserBundle\Repository\UserRepository;
use Augias\UserBundle\Repository\UserSettingRepositoryInterface;
use Augias\UserBundle\Security\EmailVerifier;
use DateTimeInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Reminds, once each, the people who stopped before their trial could be of
 * use: the address never verified (after a day), then the setup journey left
 * half way (after two quiet days). The trial emails only start with a company.
 *
 * Whoever does finish the setup is told, once, how to put Augias on their
 * phone.
 *
 * Accounts older than two weeks are left alone: they have moved on, and
 * nobody wants a reminder months later.
 *
 * @see \Augias\SaasBundle\Tests\Functional\SignupRemindersTest
 */
final readonly class SignupReminders
{
    public const string WINDOW = '-14 days';

    private const string UNVERIFIED_AFTER = '-1 day';

    public function __construct(
        private UserRepository $users,
        private UserSettingRepositoryInterface $settings,
        private UnfinishedSetup $unfinishedSetup,
        private EmailVerifier $emailVerifier,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Expects the company filter to be out of the way: these accounts mostly
     * have no company.
     *
     * @return int how many reminders went out
     */
    public function sendDue(): int
    {
        $sent = 0;

        foreach ($this->users->findEnabledCreatedSince($this->clock->now()->modify(self::WINDOW)) as $user) {
            try {
                if ($this->isVerificationDue($user)) {
                    $this->emailVerifier->sendEmailConfirmation('_verify_email', $user, $this->email($user, 'verify_reminder'));
                    $this->settings->saveSetting($user, UserSettingType::VerifyReminderSentAt, $this->clock->now()->format(DateTimeInterface::ATOM));
                    ++$sent;
                } elseif ($user->isVerified() && $this->unfinishedSetup->isReminderDue($user)) {
                    $this->mailer->send($this->email($user, 'finish_setup'));
                    $this->unfinishedSetup->markReminded($user);
                    ++$sent;
                } elseif ($this->isPhoneInstallDue($user)) {
                    $this->mailer->send($this->email($user, 'install_phone'));
                    $this->settings->saveSetting($user, UserSettingType::PhoneInstallSentAt, $this->clock->now()->format(DateTimeInterface::ATOM));
                    ++$sent;
                }
            } catch (Throwable $e) {
                // Not marked as sent: the next run tries again.
                $this->logger->error('Sign-up reminder failed', [
                    'user_id' => $user->getId()?->toString(),
                    'exception' => $e,
                ]);
            }
        }

        return $sent;
    }

    private function isVerificationDue(User $user): bool
    {
        return ! $user->isVerified()
            && $user->getCreated() <= $this->clock->now()->modify(self::UNVERIFIED_AFTER)
            && ! $this->settings->getSetting($user, UserSettingType::VerifyReminderSentAt) instanceof UserSetting;
    }

    /**
     * The journey gone through to its end: not dismissed, and not skipped by
     * someone invited into a company.
     */
    private function isPhoneInstallDue(User $user): bool
    {
        return $user->isVerified()
            && $this->settings->getSetting($user, UserSettingType::OnboardingStartedAt) instanceof UserSetting
            && $this->settings->getSetting($user, UserSettingType::OnboardComplete)?->getValue() === 'true'
            && ! $this->settings->getSetting($user, UserSettingType::PhoneInstallSentAt) instanceof UserSetting;
    }

    private function email(User $user, string $key): TemplatedEmail
    {
        $email = new TemplatedEmail()
            ->to(Address::create((string) $user->getEmail()))
            ->subject($this->translator->trans('onboarding.' . $key . '.subject', [], 'email'))
            ->htmlTemplate('@AugiasSaas/Email/Onboarding/' . $key . '.html.twig')
            ->textTemplate('@AugiasSaas/Email/Onboarding/' . $key . '.txt.twig');

        $email->getHeaders()->addTextHeader(PlatformSenderListener::PLATFORM_HEADER, '1');

        return $email;
    }
}
