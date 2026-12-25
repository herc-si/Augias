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

namespace Augias\CoreBundle\Listener;

use Augias\CoreBundle\Activity\DocumentEmail;
use Augias\CoreBundle\Company\DocumentLanguage;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;

/**
 * An e-mail that carries a document is written in its company's language, not
 * in that of the member who sends it. Ahead of the listeners that write the
 * subject, which read the language noted here.
 */
#[AsEventListener(priority: 200)]
final readonly class DocumentEmailLanguageListener
{
    public function __construct(
        private DocumentLanguage $language,
    ) {
    }

    public function __invoke(MessageEvent $event): void
    {
        $message = $event->getMessage();

        if ($message instanceof DocumentEmail && $message instanceof TemplatedEmail && null === $message->getLocale()) {
            $message->locale($this->language->of($message->activityCompany()));
        }
    }
}
