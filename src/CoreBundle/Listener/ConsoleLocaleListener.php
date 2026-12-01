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

use Locale;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use function array_pop;

/**
 * A command (the cron, the messenger worker) has no request to set PHP's
 * default locale, which stays at the container's `en_US_POSIX`. The
 * translator still speaks the application's locale, so an e-mail rendered
 * there came out in French with its dates in English: `format_date` reads
 * PHP's default. Resetting the switcher aligns both on the configured locale.
 */
final class ConsoleLocaleListener implements EventSubscriberInterface
{
    /**
     * @var list<string>
     */
    private array $previous = [];

    public function __construct(
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            ConsoleEvents::COMMAND => 'onCommand',
            ConsoleEvents::TERMINATE => 'onTerminate',
        ];
    }

    public function onCommand(): void
    {
        $this->previous[] = Locale::getDefault();
        $this->localeSwitcher->reset();
    }

    /**
     * A command run from within the process (the test bootstrap, a command
     * calling another) leaves the process as it found it.
     */
    public function onTerminate(): void
    {
        $previous = array_pop($this->previous);

        if (null !== $previous) {
            Locale::setDefault($previous);
        }
    }
}
