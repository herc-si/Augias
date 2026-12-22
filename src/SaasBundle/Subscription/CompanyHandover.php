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

namespace Augias\SaasBundle\Subscription;

use Augias\CoreBundle\Company\ClosureReason;
use Augias\CoreBundle\Company\CompanyClosure;
use Augias\UserBundle\Event\CompanyOwnershipTransferred;
use DateTimeImmutable;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * An agency handed over a company it paid for, or its manager took it over:
 * the agency's subscription stops paying for it, see
 * {@see CoveredSubscriptionProvider::handedOverTo()}.
 *
 * @see \Augias\SaasBundle\Tests\Functional\CompanyHandoverTest
 */
#[AsEventListener]
final readonly class CompanyHandover
{
    public function __construct(
        private CoveredSubscriptionProvider $coverage,
        private CompanyClosure $closure,
        private CompanyHandoverNotifier $notifier,
    ) {
    }

    public function __invoke(CompanyOwnershipTransferred $event): void
    {
        $endsAt = $this->coverage->handedOverTo($event->company, $event->owner);

        // The deletion set off by the end of the agency's subscription.
        if (ClosureReason::SubscriptionEnded === $event->company->getClosureReason()) {
            $this->closure->cancel($event->company);
        }

        if ($endsAt instanceof DateTimeImmutable) {
            $this->notifier->handedOver($event->company, $event->owner, $endsAt);
        }
    }
}
