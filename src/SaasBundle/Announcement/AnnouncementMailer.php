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

namespace Augias\SaasBundle\Announcement;

use Augias\SaasBundle\Entity\ServiceAnnouncement;
use Augias\SaasBundle\EventSubscriber\PlatformSenderListener;
use DateTimeImmutable;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Writes an announcement to one person, in the service's own name.
 */
// Public: the operator console sends itself a trial copy through it.
#[Autoconfigure(public: true)]
final readonly class AnnouncementMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private AnnouncementSchedule $schedule,
    ) {
    }

    /**
     * @throws TransportExceptionInterface
     */
    public function send(ServiceAnnouncement $announcement, AnnouncementPart $part, string $address): void
    {
        $closing = $part === AnnouncementPart::Closing;
        $closedAt = $announcement->getClosedAt();
        $state = $closing && $closedAt instanceof DateTimeImmutable
            ? $announcement->outcomeAt($closedAt)->value
            : $announcement->getKind()->value;

        $email = new TemplatedEmail()
            ->to(Address::create($address))
            ->subject($this->translator->trans('saas.announcement.subject.' . $state, ['%title%' => $announcement->getTitle()], 'email'))
            ->htmlTemplate('@AugiasSaas/Email/announcement.html.twig')
            ->textTemplate('@AugiasSaas/Email/announcement.txt.twig')
            ->context([
                'state' => $state,
                'title' => $announcement->getTitle(),
                'when' => $closing ? null : $this->schedule->describe($announcement),
                'message' => $closing ? $announcement->getClosingMessage() : $announcement->getMessage(),
            ]);
        $email->getHeaders()->addTextHeader(PlatformSenderListener::PLATFORM_HEADER, '1');

        $this->mailer->send($email);
    }
}
