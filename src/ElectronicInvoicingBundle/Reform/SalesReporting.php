<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\ElectronicInvoicingBundle\Reform;

use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Enum\VatExemptGround;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Enum\ReportedSales;
use Augias\SettingsBundle\SystemConfig;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use function max;
use function trim;

/**
 * Whether a company reports its sales to private individuals, or to
 * businesses abroad, and from which day. Its own choice until the law requires it: connecting a platform to
 * receive invoices is not asking for one's sales to be declared.
 *
 * The setting holds the day it was switched on rather than a yes: sales made
 * before that day were not meant to be reported, and are not caught up.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Manager\ElectronicReportManagerTest
 */
final readonly class SalesReporting
{
    public function __construct(
        private SystemConfig $systemConfig,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Whether $sales are reported at all. Care exempt under article 261 is
     * outside the reform, whoever pays for it; what the same company buys
     * abroad is not care, and stays in.
     */
    public function concerns(ReportedSales $sales, ?Company $company = null): bool
    {
        return ReportedSales::PurchasesAbroad === $sales
            || ! $this->systemConfig->isVatExempt($company)
            || VatExemptGround::Care !== $this->systemConfig->vatExemptGround($company);
    }

    /** The day it was switched on, null while it is off or has no purpose. */
    public function switchedOnSince(ReportedSales $sales, ?Company $company = null): ?DateTimeImmutable
    {
        return $this->concerns($sales, $company) ? self::day($this->systemConfig->get($sales->settingPath(), $company)) : null;
    }

    /**
     * The first day reported through $setting: the platform cannot have
     * received anything before it was connected.
     */
    public function startsOn(ReportedSales $sales, Company $company, ElectronicInvoiceProviderSetting $setting): ?DateTimeImmutable
    {
        $since = $this->switchedOnSince($sales, $company);

        if (! $since instanceof DateTimeImmutable) {
            return null;
        }

        return max($since, ($setting->getCreated() ?? $this->clock->now())->setTime(0, 0));
    }

    /** For the selected company. Switching on again what is on keeps its day. */
    public function switch(ReportedSales $sales, bool $on): void
    {
        if ($on === $this->switchedOnSince($sales) instanceof DateTimeImmutable) {
            return;
        }

        $this->systemConfig->set($sales->settingPath(), $on ? $this->clock->now()->format('Y-m-d') : null);
    }

    private static function day(?string $value): ?DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', trim((string) $value));

        return false === $day ? null : $day;
    }
}
