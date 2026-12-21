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

namespace Augias\CoreBundle\Tests\Listener;

use Augias\CoreBundle\Listener\ConsoleLocaleListener;
use Locale;
use Override;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\EventListener\ConsoleLocaleListener as FrameworkConsoleLocaleListener;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\LocaleSwitcher;

final class ConsoleLocaleListenerTest extends TestCase
{
    private string $locale;

    #[Override]
    protected function setUp(): void
    {
        $this->locale = Locale::getDefault();
    }

    #[Override]
    protected function tearDown(): void
    {
        Locale::setDefault($this->locale);
    }

    public function testACommandRunsInTheConfiguredLocale(): void
    {
        Locale::setDefault('en_US_POSIX');
        $dispatcher = $this->dispatcher('fr_FR');
        $command = new Command('app:test');

        $dispatcher->dispatch(new ConsoleCommandEvent($command, new ArrayInput([]), new NullOutput()), ConsoleEvents::COMMAND);

        self::assertSame('fr_FR', Locale::getDefault());
    }

    /**
     * The test bootstrap runs doctrine:schema:update in the suite's own
     * process: had the locale it set stayed, every test after it would format
     * its dates in the installation's language.
     */
    public function testACommandLeavesTheProcessInTheLocaleItFound(): void
    {
        Locale::setDefault('en_US_POSIX');
        $dispatcher = $this->dispatcher('fr_FR');
        $command = new Command('app:test');
        $input = new ArrayInput([]);
        $output = new NullOutput();

        $dispatcher->dispatch(new ConsoleCommandEvent($command, $input, $output), ConsoleEvents::COMMAND);
        $dispatcher->dispatch(new ConsoleTerminateEvent($command, $input, $output, Command::SUCCESS), ConsoleEvents::TERMINATE);

        self::assertSame('en_US_POSIX', Locale::getDefault());
    }

    private function dispatcher(string $configuredLocale): EventDispatcher
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new FrameworkConsoleLocaleListener($configuredLocale, new RequestStack()));
        $dispatcher->addSubscriber(new ConsoleLocaleListener(new LocaleSwitcher($configuredLocale, [])));

        return $dispatcher;
    }
}
