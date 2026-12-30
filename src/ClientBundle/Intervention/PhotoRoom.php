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

namespace Augias\ClientBundle\Intervention;

use Augias\ClientBundle\Repository\InterventionPhotoRepository;
use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\Feature\Feature;
use Augias\SaasBundle\Subscription\CoveredSubscriptionProvider;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use function max;

/**
 * How much room a company's plan gives its photographs.
 *
 * The room is the subscription's: the companies an agency plan covers share
 * it, or five of them would take five times what was sold. Self-hosted, there
 * is no plan and no limit.
 *
 * @see \Augias\SaasBundle\Tests\Functional\PhotoStorageLimitTest
 */
final readonly class PhotoRoom
{
    public function __construct(
        private FeatureGate $featureGate,
        private InterventionPhotoRepository $photos,
        private ?CoveredSubscriptionProvider $coverage = null,
    ) {
    }

    /**
     * Null when nothing limits it.
     */
    public function of(Company $company): ?PhotoUsage
    {
        $limit = $this->featureGate->resolve(Feature::PhotoStorage->value, $company);

        if ($limit->isUnlimited()) {
            return null;
        }

        return new PhotoUsage(
            $this->photos->sizeOf($this->sharing($company)),
            max(0, $limit->asInt()) * PhotoUsage::MEGABYTE,
        );
    }

    /**
     * @return non-empty-list<Company>
     */
    private function sharing(Company $company): array
    {
        if (! $this->coverage instanceof CoveredSubscriptionProvider) {
            return [$company];
        }

        $host = $this->coverage->hostOf($company) ?? $company;

        return [$host, ...$this->coverage->coveredBy($host)];
    }
}
