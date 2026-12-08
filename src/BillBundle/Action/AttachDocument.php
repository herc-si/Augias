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

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Storage\BillDocuments;
use Augias\CoreBundle\Storage\DocumentStorage;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use function array_keys;

/**
 * Attaches the supplier's invoice to a purchase from its page, whatever its
 * status: the file changes no figure, and is often found after the payment.
 *
 * @see \Augias\BillBundle\Tests\Functional\BillDocumentTest
 */
final readonly class AttachDocument
{
    public function __construct(
        private BillDocuments $documents,
        private ValidatorInterface $validator,
        private CsrfTokenManagerInterface $csrf,
        private RouterInterface $router,
    ) {
    }

    public function __invoke(Bill $bill, Request $request, Session $session): RedirectResponse
    {
        if (! $bill->acceptsDocument()) {
            throw new NotFoundHttpException('The invoice received through the platform is the document.');
        }

        $back = new RedirectResponse($this->router->generate('_bills_view', ['id' => $bill->getId()]));

        if (! $this->csrf->isTokenValid(new CsrfToken('bill_document' . $bill->getId(), $request->request->getString('_token')))) {
            $session->getFlashBag()->add('danger', 'bill.import.invalid_token');

            return $back;
        }

        $file = $request->files->get('document');

        if (! $file instanceof UploadedFile || $this->validator->validate($file, new File(
            maxSize: DocumentStorage::MAX_SIZE,
            mimeTypes: array_keys(DocumentStorage::ALLOWED_TYPES),
        ))->count() > 0) {
            $session->getFlashBag()->add('danger', 'bill.document.rejected');

            return $back;
        }

        $this->documents->attach($bill, $file);
        $session->getFlashBag()->add('success', 'bill.document.attached');

        return $back;
    }
}
