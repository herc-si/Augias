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

namespace Augias\CoreBundle\Twig\Extension;

use Augias\CoreBundle\Company\ClosureWarning;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Uid\Ulid;
use Twig\Attribute\AsTwigFunction;

/**
 * `closure_warnings()`: what the bundles have to say before the current
 * company is closed, as fragments to include in the closure dialog.
 */
final readonly class ClosureWarningsExtension
{
    /**
     * @param iterable<ClosureWarning> $warnings
     */
    public function __construct(
        #[AutowireIterator(ClosureWarning::TAG)]
        private iterable $warnings,
        private CompanySelector $companySelector,
        private CompanyRepository $companies,
    ) {
    }

    /**
     * @return list<array{template: string, context: array<string, mixed>}>
     */
    #[AsTwigFunction('closure_warnings')]
    public function warnings(string $occasion = ClosureWarning::CLOSURE): array
    {
        $companyId = $this->companySelector->getCompany();
        $company = $companyId instanceof Ulid ? $this->companies->find($companyId) : null;

        if (! $company instanceof Company) {
            return [];
        }

        $fragments = [];

        foreach ($this->warnings as $warning) {
            $fragment = $warning->warningFor($company, $occasion);

            if ($fragment !== null) {
                $fragments[] = $fragment;
            }
        }

        return $fragments;
    }
}
