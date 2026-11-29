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

namespace Augias\SaasBundle\Gift;

use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Entity\GiftedTime;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Reads the time offered to companies.
 */
// Public: the operator console, which is not part of Augias, calls it.
#[Autoconfigure(public: true)]
final readonly class GiftedTimes
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Newest first.
     *
     * @return list<GiftedTime>
     */
    public function of(Company $company): array
    {
        /** @var list<GiftedTime> */
        return $this->entityManager->getRepository(GiftedTime::class)->findBy(['company' => $company], ['grantedAt' => 'DESC']);
    }

    /**
     * Whether the trial a company is in now was offered on this plan: by an
     * invitation, or by an operator. Subscribing to that plan before the end
     * then keeps the rest of it, as subscribing to the default trial's plan
     * does. A trial offered on one plan is not a free start on a higher one.
     */
    public function coversTrialOn(Company $company, Plan $plan, DateTimeInterface $trialEnd): bool
    {
        foreach ($this->of($company) as $gift) {
            if ($gift->getPlan()?->getId()->equals($plan->getId()) === true && $gift->getNewEnd()->getTimestamp() === $trialEnd->getTimestamp()) {
                return true;
            }
        }

        return false;
    }
}
