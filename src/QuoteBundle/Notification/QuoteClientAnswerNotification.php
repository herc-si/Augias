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

namespace Augias\QuoteBundle\Notification;

use Augias\NotificationBundle\Attribute\AsNotification;
use Augias\NotificationBundle\Enum\NotificationCategory;
use Augias\NotificationBundle\Notification\NotificationMessage;
use Augias\QuoteBundle\Entity\Quote;
use Override;
use Symfony\Bridge\Twig\Mime\NotificationEmail;
use Symfony\Component\Notifier\Message\EmailMessage;
use Symfony\Component\Notifier\Recipient\EmailRecipientInterface;
use Twig\Environment;

/**
 * The client answered a quote from their link: accepted under their name, or
 * declined with their reason. On by default, unlike the status changes, which
 * mostly echo what the company did itself: this one is news, and the quote
 * now waits for the company (to make the invoice, or to follow up).
 *
 * Parameters: quote, answer ("accept" or "decline"), name, reason.
 */
#[AsNotification(
    name: self::EVENT,
    title: 'Quote Answered by the Client',
    description: 'When a client accepts or declines a quote from their link',
    icon: 'tabler:file-check',
    category: NotificationCategory::QUOTE,
    defaultOn: true,
)]
class QuoteClientAnswerNotification extends NotificationMessage
{
    public const EVENT = 'quote_client_answer';

    final public const string HTML_TEMPLATE = '@AugiasQuote/Email/client_answer.html.twig';

    final public const string TEXT_TEMPLATE = '@AugiasQuote/Email/client_answer.text.twig';

    public function getTextContent(Environment $twig): string
    {
        return $twig->render(self::TEXT_TEMPLATE, $this->getParameters());
    }

    #[Override]
    public function getSubject(): string
    {
        return 'decline' === ($this->getParameters()['answer'] ?? null)
            ? 'quote.client_answer.subject_declined'
            : 'quote.client_answer.subject_accepted';
    }

    #[Override]
    public function getSubjectParameters(): array
    {
        $quote = $this->getParameters()['quote'] ?? null;

        return [
            '%id%' => $quote instanceof Quote ? (string) $quote->getQuoteId() : '',
            '%client%' => $quote instanceof Quote ? (string) $quote->getClient()?->getName() : '',
        ];
    }

    #[Override]
    public function asEmailMessage(EmailRecipientInterface $recipient, ?string $transport = null): EmailMessage
    {
        $message = parent::asEmailMessage($recipient, $transport);

        $email = $message->getMessage();

        if ($email instanceof NotificationEmail) {
            $email->textTemplate(self::TEXT_TEMPLATE);
            $email->htmlTemplate(self::HTML_TEMPLATE);
            $email->context($this->getParameters());
            $email->importance(NotificationEmail::IMPORTANCE_HIGH);
        }

        return $message;
    }
}
