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

namespace Augias\AccountingBundle\Action\Report;

use Augias\AccountingBundle\Report\SalesAndPurchases as Report;
use Augias\SettingsBundle\SystemConfig;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use function implode;
use function max;
use function min;
use function sprintf;
use function str_replace;

/**
 * The « Ventes et achats » tab of the reports page, on screen or as a CSV
 * file for a spreadsheet.
 */
final readonly class SalesAndPurchases
{
    private const int FIRST_YEAR = 2000;

    public function __construct(
        private Report $report,
        private SystemConfig $systemConfig,
        private ClockInterface $clock,
        private Environment $twig,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, string $_format = 'html'): Response
    {
        $today = $this->clock->now();
        $thisYear = (int) $today->format('Y');
        $year = max(self::FIRST_YEAR, min($thisYear, $request->query->getInt('year', $thisYear)));
        $basis = Report::ACCRUAL === $request->query->get('basis') ? Report::ACCRUAL : Report::CASH;

        $tables = $this->report->forYear($year, $basis, $today->setTime(0, 0));

        if ('csv' === $_format) {
            return $this->csv($tables, $year, $basis);
        }

        return new Response($this->twig->render('@AugiasAccounting/Report/sales_and_purchases.html.twig', [
            'report' => 'balance',
            'tables' => $tables,
            'year' => $year,
            'thisYear' => $thisYear,
            // The months still to come show nothing rather than zeros.
            'lastMonth' => $year === $thisYear ? (int) $today->format('n') : 12,
            'basis' => $basis,
            'vatExempt' => $this->systemConfig->isVatExempt(),
        ]));
    }

    /**
     * Semicolons, a decimal comma and a byte order mark, as the other reports.
     *
     * @param array<string, array{months: array<int, array{sales: BigInteger, purchases: BigInteger, fees: BigInteger, contributions: BigInteger, balance: BigInteger, estimated: bool}>, sales: BigInteger, purchases: BigInteger, fees: BigInteger, feesBilled: BigInteger, contributions: BigInteger, estimated: BigInteger, balance: BigInteger}> $tables
     */
    private function csv(array $tables, int $year, string $basis): Response
    {
        $t = fn (string $key): string => $this->translator->trans('report.balance.' . $key);

        $csv = "\xEF\xBB\xBF" . implode(';', [$t('month'), $this->translator->trans('report.column.currency'), $t('sales'), $t('purchases'), $t('fees'), $t('contributions'), $t('balance')]) . "\r\n";

        foreach ($tables as $currency => $table) {
            foreach ($table['months'] as $month => $row) {
                $csv .= implode(';', [sprintf('%04d-%02d', $year, $month), $currency, $this->amount($row['sales']), $this->amount($row['purchases']), $this->amount($row['fees']), $this->amount($row['contributions']), $this->amount($row['balance'])]) . "\r\n";
            }

            $csv .= implode(';', [(string) $year, $currency, $this->amount($table['sales']), $this->amount($table['purchases']), $this->amount($table['fees']), $this->amount($table['contributions']), $this->amount($table['balance'])]) . "\r\n";
        }

        return new Response($csv, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, sprintf('ventes-et-achats-%s-%d.csv', Report::CASH === $basis ? 'tresorerie' : 'factures', $year)),
        ]);
    }

    private function amount(BigInteger $minor): string
    {
        return str_replace('.', ',', (string) $minor->toBigDecimal()->dividedBy(100, 2, RoundingMode::HalfEven));
    }
}
