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

namespace Augias\SaasBundle\MessageHandler;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\SaasBundle\Announcement\AnnouncementMailer;
use Augias\SaasBundle\Entity\ServiceAnnouncementDelivery;
use Augias\SaasBundle\Message\SendAnnouncementEmail;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * One message per person: a refused address neither holds back the others nor
 * has them written to twice when Messenger tries again.
 */
#[AsMessageHandler]
final readonly class SendAnnouncementEmailHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CompanySelector $companySelector,
        private AnnouncementMailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SendAnnouncementEmail $message): void
    {
        // The worker may still be in the company of the message before.
        $this->companySelector->reset();

        $delivery = $this->entityManager->find(ServiceAnnouncementDelivery::class, $message->deliveryId);

        // Gone with its account, or already sent by an earlier attempt.
        if (! $delivery instanceof ServiceAnnouncementDelivery || $delivery->getSentAt() instanceof DateTimeImmutable) {
            return;
        }

        try {
            $this->mailer->send($delivery->getAnnouncement(), $delivery->getPart(), (string) $delivery->getUser()->getEmail());
            $delivery->markSent($this->now());
        } catch (TransportExceptionInterface $e) {
            $delivery->markFailed($this->now());

            // Messenger tries again; the console shows the failure meanwhile.
            throw $e;
        } finally {
            $this->entityManager->flush();
        }
    }

    private function now(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->clock->now());
    }
}
