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

namespace Augias\NotificationBundle\Notification;

use Augias\UserBundle\Enum\CompanyPermission;
use Symfony\Bridge\Twig\Mime\NotificationEmail;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Message\EmailMessage;
use Symfony\Component\Notifier\Notification\ChatNotificationInterface;
use Symfony\Component\Notifier\Notification\EmailNotificationInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Recipient\EmailRecipientInterface;
use Symfony\Component\Notifier\Recipient\RecipientInterface;
use Twig\Environment;

abstract class NotificationMessage extends Notification implements EmailNotificationInterface, ChatNotificationInterface
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        private array $parameters = [],
        string $subject = '',
        array $channels = []
    ) {
        parent::__construct($subject, $channels);
    }

    /**
     * @return array<string, mixed>
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function setParameters(array $parameters): static
    {
        $this->parameters = $parameters;

        return $this;
    }

    /**
     * What a member must be allowed to see to be told this, whatever they
     * ticked: a role that closes a page closes the messages about it.
     */
    public function requiredPermission(): CompanyPermission
    {
        return CompanyPermission::BillingRead;
    }

    abstract public function getTextContent(Environment $twig): string;

    /**
     * Placeholders for a subject that is a translation key, such as the
     * number of the document it is about.
     *
     * @return array<string, string>
     */
    public function getSubjectParameters(): array
    {
        return [];
    }

    public function asEmailMessage(EmailRecipientInterface $recipient, ?string $transport = null): EmailMessage
    {
        $message = EmailMessage::fromNotification($this, $recipient);

        $email = $message->getMessage();

        if ($email instanceof NotificationEmail) {
            $email->markAsPublic();
        }

        return $message;
    }

    public function asChatMessage(RecipientInterface $recipient, ?string $transport = null): ChatMessage
    {
        return ChatMessage::fromNotification($this);
    }
}
