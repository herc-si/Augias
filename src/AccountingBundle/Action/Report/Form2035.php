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

use Augias\AccountingBundle\Report\Form2035 as Report;
use Augias\AccountingBundle\Service\AccountingProfileProvider;
use Augias\AccountingBundle\Service\CompanyBooks;
use Augias\AccountingBundle\Service\CurrentCompany;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use function implode;
use function max;
use function min;
use function sprintf;
use function str_replace;

/**
 * The year on the lines of the form 2035, to copy out or hand to an accountant.
 */
final readonly class Form2035
{
    private const int FIRST_YEAR = 2000;

    public function __construct(
        private Report $report,
        private AccountingProfileProvider $profileProvider,
        private CompanyBooks $books,
        private CurrentCompany $currentCompany,
        private ClockInterface $clock,
        private Environment $twig,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, string $_format = 'html'): Response
    {
        $profile = $this->profileProvider->forCompany();

        if (! $this->books->filesForm2035($profile)) {
            throw new NotFoundHttpException('This company does not declare its profit on the form 2035.');
        }

        $thisYear = (int) $this->clock->now()->format('Y');
        $year = max(self::FIRST_YEAR, min($thisYear, $request->query->getInt('year', $thisYear)));
        $form = $this->report->forYear($this->currentCompany->require(), $year, $profile->currencyCode);

        if ('csv' === $_format) {
            return $this->csv($form, $year);
        }

        return new Response($this->twig->render('@AugiasAccounting/Report/form_2035.html.twig', [
            'form' => $form,
            'year' => $year,
            'thisYear' => $thisYear,
            'currency' => $profile->currencyCode,
        ]));
    }

    /**
     * Semicolons, a decimal comma and a byte order mark, as the other reports.
     *
     * @param array{income: list<array{line: int, box: string|null, amount: BigInteger}>, netReceipts: BigInteger, totalIncome: BigInteger, expenses: list<array{line: int, box: string|null, amount: BigInteger}>, subtotals: array<string, BigInteger>, totalExpenses: BigInteger, result: BigInteger, ...} $form
     */
    private function csv(array $form, int $year): Response
    {
        $t = fn (string $key): string => $this->translator->trans('accounting.form_2035.' . $key);
        $rows = [[$t('line'), $t('box'), $t('heading'), $t('amount')]];
        $add = function (int $line, string $box, BigInteger $amount) use (&$rows, $t): void {
            $rows[] = [(string) $line, $box, str_replace(';', ',', $t('lines.' . $line)), str_replace('.', ',', (string) $amount->toBigDecimal()->dividedBy(100, 2, RoundingMode::HalfEven))];
        };

        foreach ($form['income'] as $row) {
            $add($row['line'], (string) $row['box'], $row['amount']);

            if (3 === $row['line']) {
                $add(4, 'AD', $form['netReceipts']);
            }
        }

        $add(7, 'AG', $form['totalIncome']);

        foreach ($form['expenses'] as $row) {
            $add($row['line'], (string) $row['box'], $row['amount']);
        }

        $add(33, 'BR', $form['totalExpenses']);
        $form['result']->isNegative() ? $add(39, 'CF', $form['result']->abs()) : $add(34, 'CA', $form['result']);

        return new Response("\xEF\xBB\xBF" . implode("\r\n", array_map(static fn (array $row): string => implode(';', $row), $rows)) . "\r\n", Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, sprintf('declaration-2035-%d.csv', $year)),
        ]);
    }
}
