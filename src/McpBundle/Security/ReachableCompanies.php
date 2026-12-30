<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\McpBundle\Security;

use Augias\CoreBundle\Company\UserEligibleCompanies;
use Augias\CoreBundle\Contracts\PaidSubscriptionGateInterface;
use Augias\CoreBundle\Entity\Company;
use Augias\UserBundle\Entity\User;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use function array_any;
use function array_filter;
use function array_values;
use function count;
use function mb_strtolower;
use function trim;

/**
 * The companies an assistant can be let into: the person's own, whose plan
 * includes MCP. And which of them a tool call is about.
 *
 * @see \Augias\McpBundle\Tests\Functional\AllCompaniesTest
 */
final readonly class ReachableCompanies
{
    public function __construct(
        private UserEligibleCompanies $eligibleCompanies,
        private FeatureGate $featureGate,
        private PaidSubscriptionGateInterface $paidSubscriptionGate,
    ) {
    }

    /**
     * @return list<Company>
     */
    public function of(User $user): array
    {
        return $this->withMcpAccess($this->eligibleCompanies->getFor($user));
    }

    /**
     * MCP is a paid-plan feature. The feature gate alone allows trial tenants
     * on a higher plan, so on SaaS a paid subscription is additionally
     * required. On self-hosted NullPaidSubscriptionGate returns true.
     *
     * @param list<Company> $companies
     *
     * @return list<Company>
     */
    public function withMcpAccess(array $companies): array
    {
        return array_values(array_filter(
            $companies,
            fn (Company $company): bool => $this->featureGate->isEnabled('mcp_access', $company)
                && $this->paidSubscriptionGate->isPaid($company),
        ));
    }

    /**
     * Whether the plan of one of them includes MCP, paid for or still on trial:
     * a customer on trial is told to subscribe, not to take the plan they have.
     *
     * @param list<Company> $companies
     */
    public function onPlanWithMcp(array $companies): bool
    {
        return array_any($companies, fn (Company $company): bool => $this->featureGate->isEnabled('mcp_access', $company));
    }

    /**
     * The company of that id or name; null when none is, or when two share it.
     *
     * @param list<Company> $companies
     */
    public function named(array $companies, string $name): ?Company
    {
        $name = mb_strtolower(trim($name));

        foreach ($companies as $company) {
            // Compared as written, not read as an id: any name of sixteen
            // letters is also a valid one, in binary.
            if ($company->getId()->toRfc4122() === $name || mb_strtolower($company->getId()->toBase32()) === $name) {
                return $company;
            }
        }

        $found = array_values(array_filter(
            $companies,
            static fn (Company $company): bool => mb_strtolower(trim($company->getName())) === $name,
        ));

        return 1 === count($found) ? $found[0] : null;
    }
}
