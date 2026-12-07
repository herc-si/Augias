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

namespace Augias\SaasBundle\Command;

use Augias\SaasBundle\Onboarding\SignupReminders;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Scheduler\Attribute\AsCronTask;
use function sprintf;

/**
 * On the schedule of the trial emails, which wait for these reminders.
 *
 * @see \Augias\SaasBundle\Tests\Functional\SignupRemindersTest
 */
#[AsCommand(
    name: 'augias:saas:send-signup-reminders',
    description: 'Remind people who did not verify their address or finish setting up their account, and tell those who did how to install Augias on their phone',
)]
#[AsCronTask(expression: '#hourly', schedule: 'onboarding_emails')]
final class SendSignupRemindersCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SignupReminders $reminders,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        $filters = $this->entityManager->getFilters();
        $companyFilterEnabled = $filters->isEnabled('company');

        if ($companyFilterEnabled) {
            $filters->suspend('company');
        }

        try {
            $sent = $this->reminders->sendDue();
        } finally {
            if ($companyFilterEnabled) {
                $filters->restore('company');
            }
        }

        $this->io->success(sprintf('Sent %d sign-up email(s)', $sent));

        return self::SUCCESS;
    }
}
