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

namespace Augias\PaymentBundle\Action;

use Augias\PaymentBundle\Manager\PaymentStats;
use Augias\PaymentBundle\Repository\PaymentRepository;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use DateMalformedStringException;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\HttpFoundation\Request;

final readonly class Index
{
    public function __construct(
        private PaymentStats $paymentStats,
        private PaymentRepository $payments,
    ) {
    }

    /**
     * @return array{stats: array<string, mixed>, fees: list<array{month: string, currency: string, paid: int, fee: int, net: int}>}
     * @throws MathException
     * @throws DateMalformedStringException
     */
    #[Template('@AugiasPayment/Default/index.html.twig')]
    public function __invoke(Request $request): array
    {
        return [
            'stats' => $this->paymentStats->getStatistics(),
            'fees' => $this->payments->feesByMonth(CarbonImmutable::now()->startOfMonth()->subMonths(2)),
        ];
    }
}
