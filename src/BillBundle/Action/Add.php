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
use Augias\BillBundle\Form\Type\BillType;
use Augias\BillBundle\Import\PdfInvoiceReader;
use Augias\BillBundle\Manager\SupplierResolver;
use Augias\BillBundle\Storage\BillDocuments;
use Augias\BillBundle\Tax\FranchiseVatNotice;
use Augias\ClientBundle\Entity\Client;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Doctrine\Persistence\ManagerRegistry;
use Money\Currency;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use function assert;

final readonly class Add
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private RouterInterface $router,
        private ManagerRegistry $doctrine,
        private BillDocuments $documents,
        private SupplierResolver $suppliers,
        private PdfInvoiceReader $pdfReader,
        private CompanySelector $companySelector,
        private CompanyRepository $companies,
        private FranchiseVatNotice $franchiseVat,
    ) {
    }

    /**
     * @return array{form: FormView, readsPdf: bool}|Response
     */
    #[Template('@AugiasBill/Default/form.html.twig')]
    public function __invoke(Request $request): array | Response
    {
        $bill = new Bill();
        $bill->setCurrencyCode('EUR');

        $form = $this->formFactory->create(BillType::class, $bill, [
            'currency' => new Currency($bill->getCurrencyCode()),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager = $this->doctrine->getManager();

            /** @var Client|null $supplier */
            $supplier = $form->get('supplier')->getData();
            $newSupplierName = trim((string) $form->get('newSupplierName')->getData());

            if (! $supplier instanceof Client && $newSupplierName !== '') {
                // The one of that name if there is one: names are unique.
                $supplier = $this->suppliers->resolve($this->company(), $newSupplierName, null);
            }

            // The form-level SUBMIT listener already rejected the case where
            // neither field was filled, so $supplier is guaranteed here.
            $bill->setSupplier($supplier);

            $entityManager->persist($bill);
            $entityManager->flush();

            $document = $form->has('document') ? $form->get('document')->getData() : null;

            if ($document instanceof UploadedFile) {
                $this->documents->attach($bill, $document);
            }

            $session = $request->getSession();
            assert($session instanceof Session);
            $session->getFlashBag()->add('success', 'bill.create.success');

            $owed = $this->franchiseVat->message($bill);

            if (null !== $owed) {
                $session->getFlashBag()->add('warning', $owed);
            }

            return new RedirectResponse($this->router->generate('_bills_view', ['id' => $bill->getId()]));
        }

        return [
            'form' => $form->createView(),
            'readsPdf' => $this->pdfReader->isAvailable($this->company()),
        ];
    }

    private function company(): Company
    {
        $company = $this->companies->find($this->companySelector->getCompany());

        return $company instanceof Company ? $company : throw new NotFoundHttpException();
    }
}
