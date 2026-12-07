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

namespace Augias\PaymentBundle\Command;

use Augias\PaymentBundle\PayPal\PayPalPaymentRefresher;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Scheduler\Attribute\AsCronTask;
use function sprintf;

/**
 * @see PayPalPaymentRefresher
 */
#[AsCommand(
    name: 'augias:payments:refresh-paypal',
    description: 'Ask PayPal what became of the payments it had not settled',
)]
#[AsCronTask('#hourly', schedule: 'refresh_paypal_payments')]
final class RefreshPayPalPaymentsCommand extends Command
{
    public function __construct(
        private readonly PayPalPaymentRefresher $refresher,
    ) {
        parent::__construct();
    }

    protected function handle(): int
    {
        $this->io->success(sprintf('Settled %d PayPal payment(s)', $this->refresher->refresh()));

        return self::SUCCESS;
    }
}
