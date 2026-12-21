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

namespace Augias\CoreBundle\Company;

use Augias\CoreBundle\Entity\Company;
use Augias\SettingsBundle\SystemConfig;
use function trim;

/**
 * The professional insurance a company enters with its own (Settings ›
 * Company), read by every quote and invoice it prints.
 *
 * @see \Augias\CoreBundle\Tests\Functional\ProfessionalInsuranceTest
 */
final readonly class CompanyProfessionalInsurance
{
    public const string KIND = 'system/company/insurance/kind';

    public const string INSURER = 'system/company/insurance/insurer';

    public const string POLICY_NUMBER = 'system/company/insurance/policy_number';

    public const string COVERAGE = 'system/company/insurance/coverage';

    public function __construct(
        private SystemConfig $systemConfig,
    ) {
    }

    /**
     * Null without an insurer: the rest says nothing a client can act on.
     */
    public function get(?Company $company = null): ?ProfessionalInsurance
    {
        $insurer = $this->text(self::INSURER, $company);

        if (null === $insurer) {
            return null;
        }

        return new ProfessionalInsurance(
            $insurer,
            $this->text(self::KIND, $company),
            $this->text(self::POLICY_NUMBER, $company),
            $this->text(self::COVERAGE, $company),
        );
    }

    private function text(string $key, ?Company $company): ?string
    {
        $value = trim((string) $this->systemConfig->get($key, $company));

        return '' === $value ? null : $value;
    }
}
