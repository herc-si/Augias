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

namespace Augias\BillBundle\Action;

use const PATHINFO_EXTENSION;
use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Storage\BillDocuments;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use function pathinfo;
use function sprintf;
use function str_replace;

/**
 * Hands back the supplier's document attached to a bill. The path is read
 * off the bill, never the request, and resolved by {@see BillDocuments},
 * which keeps it inside the documents' storage.
 */
final readonly class DownloadDocument
{
    public function __construct(
        private BillDocuments $documents,
    ) {
    }

    public function __invoke(Bill $bill): BinaryFileResponse
    {
        $resolved = $this->documents->path($bill);

        if (null === $resolved) {
            throw new NotFoundHttpException();
        }

        $response = new BinaryFileResponse($resolved);
        $response->setContentDisposition(
            HeaderUtils::DISPOSITION_INLINE,
            // A supplier's number may hold a slash, which a file name may not.
            sprintf('facture-%s.%s', str_replace(['/', '\\'], '-', $bill->getBillNumber() ?? (string) $bill->getId()), pathinfo($resolved, PATHINFO_EXTENSION)),
            sprintf('invoice.%s', pathinfo($resolved, PATHINFO_EXTENSION)),
        );
        $response->headers->set('Content-Type', $bill->getDocumentMimeType() ?? 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
