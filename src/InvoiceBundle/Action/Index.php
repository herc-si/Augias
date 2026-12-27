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

namespace Augias\InvoiceBundle\Action;

use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\PaymentBundle\Repository\PaymentRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\HttpFoundation\Request;

final readonly class Index
{
    public function __construct(
        private InvoiceRepository $invoiceRepository,
        private PaymentRepository $paymentRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[Template('@AugiasInvoice/Default/index.html.twig')]
    public function __invoke(Request $request): array
    {
        $isArchived = $request->query->get('archived', '0') === '1';

        // Get invoice counts by status
        $pendingCount = $this->invoiceRepository->getCountByStatus(InvoiceStatus::Pending);
        $paidCount = $this->invoiceRepository->getCountByStatus(InvoiceStatus::Paid);
        $cancelledCount = $this->invoiceRepository->getCountByStatus(InvoiceStatus::Cancelled);
        $draftCount = $this->invoiceRepository->getCountByStatus(InvoiceStatus::Draft);
        $overdueCount = $this->invoiceRepository->getCountByStatus(InvoiceStatus::Overdue);

        // Calculate total active invoices
        $totalActiveInvoices = $pendingCount + $paidCount + $cancelledCount + $draftCount + $overdueCount;

        $totalArchivedInvoices = $this->invoiceRepository->count(['archived' => true]);

        return [
            'recurring' => false,
            'isArchived' => $isArchived,
            'totalActiveInvoices' => $totalActiveInvoices,
            'totalArchivedInvoices' => $totalArchivedInvoices,
            'pendingCount' => $pendingCount,
            'paidCount' => $paidCount,
            'overdueCount' => $overdueCount,
            'draftCount' => $draftCount,
            'invoicesThisMonth' => $this->invoiceRepository->countCreatedInMonth($this->clock->now()),
            'status_list_count' => [
                InvoiceStatus::Pending->value => $pendingCount,
                InvoiceStatus::Paid->value => $paidCount,
                InvoiceStatus::Cancelled->value => $cancelledCount,
                InvoiceStatus::Draft->value => $draftCount,
                InvoiceStatus::Overdue->value => $overdueCount,
            ],
            'total_income' => $this->paymentRepository->getTotalIncome(),
            'total_outstanding' => $this->invoiceRepository->getTotalOutstandingByCurrency(),
        ];
    }
}
