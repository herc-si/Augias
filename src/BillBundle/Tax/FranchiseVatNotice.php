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

namespace Augias\BillBundle\Tax;

use Augias\BillBundle\Entity\Bill;
use Augias\MoneyBundle\Formatter\MoneyFormatterInterface;
use Augias\SettingsBundle\SystemConfig;
use Money\Currency;
use Money\Money;
use Symfony\Contracts\Translation\TranslatorInterface;
use function str_replace;

/**
 * Said once a purchase is saved, to a company in franchise en base whom it
 * makes owe VAT: a VAT return would otherwise turn up on its dashboard
 * with nothing to say where it came from.
 *
 * @see \Augias\BillBundle\Tests\Tax\FranchiseVatNoticeTest
 */
final readonly class FranchiseVatNotice
{
    public function __construct(
        private SystemConfig $systemConfig,
        private ReverseCharge $reverseCharge,
        private MoneyFormatterInterface $formatter,
        private TranslatorInterface $translator,
    ) {
    }

    public function message(Bill $bill): ?string
    {
        $issued = $bill->getIssueDate();

        // Undated, it falls on no return: nothing to announce.
        if (null === $issued || ! $this->systemConfig->isVatExempt() || $bill->isCreditNote() || ! $this->reverseCharge->appliesUnderFranchise($bill)) {
            return null;
        }

        $tax = new Money((string) $this->reverseCharge->tax($bill), new Currency($bill->getCurrencyCode()));

        return $this->translator->trans('bill.franchise_vat_owed', [
            '%amount%' => $this->formatter->format($tax),
            '%rate%' => str_replace('.', ',', $this->reverseCharge->rate($bill)),
            '%month%' => $issued->format('m/Y'),
        ]);
    }
}
