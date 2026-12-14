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

namespace Augias\SettingsBundle\Mcp;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\McpBundle\Mcp\Attribute\McpScopeRequired;
use Augias\McpBundle\Mcp\McpScopeGuard;
use Augias\McpBundle\Security\McpScope;
use Augias\SettingsBundle\SystemConfig;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Symfony\Component\Uid\Ulid;

final readonly class SettingsReadTools
{
    public function __construct(
        private CompanyRepository $companyRepository,
        private CompanySelector $companySelector,
        private McpScopeGuard $scopeGuard,
        private SystemConfig $config,
    ) {
    }

    /**
     * Basic information about the company this token is bound to.
     *
     * @return array{id: string, name: string, currency: string|null}
     */
    #[McpTool(name: 'get_company_info', description: 'Return id, name, and currency of the active company. To check its settings: check_company_setup.')]
    #[McpScopeRequired(McpScope::Read)]
    public function getCompanyInfo(): array
    {
        $this->scopeGuard->require(McpScope::Read);

        $companyId = $this->companySelector->getCompany();

        if (! $companyId instanceof Ulid) {
            throw new ToolCallException('No active company on this request.');
        }

        $company = $this->companyRepository->find($companyId);

        if (! $company instanceof Company) {
            throw new ToolCallException('Active company not found.');
        }

        return [
            'id' => $company->getId()->toRfc4122(),
            'name' => $company->getName(),
            // From the settings: Company::$currency is not mapped, and said
            // « devise non renseignée » for a company in euros (14/12/2026).
            'currency' => $this->config->get(SystemConfig::CURRENCY_CONFIG_PATH),
        ];
    }
}
