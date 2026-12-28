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

use Augias\SaasBundle\Payment\Stripe\SubscriptionFeeReader;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Scheduler\Attribute\AsCronTask;
use function sprintf;

/**
 * @see StripeFeeReader
 */
#[AsCommand(
    name: 'augias:saas:read-stripe-fees',
    description: 'Ask Stripe what it kept on the subscription payments of the last days',
)]
#[AsCronTask('#hourly', schedule: 'read_subscription_fees')]
final class ReadSubscriptionFeesCommand extends Command
{
    public function __construct(
        private readonly SubscriptionFeeReader $reader,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'How many days back to look', '7');
    }

    protected function handle(): int
    {
        $this->io->success(sprintf('Read the fee of %d subscription payment(s)', $this->reader->readMissing((int) $this->io->getOption('days'))));

        return self::SUCCESS;
    }
}
