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

namespace Augias\AccountingBundle\Action\Bank;

use Augias\AccountingBundle\Entity\BankAccount;
use Augias\AccountingBundle\Repository\BankTransactionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Removes a bank account nothing was imported into — one replaced by another,
 * or entered by mistake. Its lines would go with it, and what they prove: an
 * account that has some is kept.
 *
 * @see \Augias\AccountingBundle\Tests\Functional\BankPageTest::testAnAccountWithoutStatementsIsDeletedAndTheOthersAreKept
 */
final readonly class DeleteAccount
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BankTransactionRepository $transactions,
        private CsrfTokenManagerInterface $csrf,
        private RouterInterface $router,
    ) {
    }

    public function __invoke(BankAccount $account, Request $request, Session $session): RedirectResponse
    {
        $back = new RedirectResponse($this->router->generate('_accounting_bank', ['account' => $account->getId()]));

        if (! $this->csrf->isTokenValid(new CsrfToken('bank', (string) $request->request->get('_token')))) {
            $session->getFlashBag()->add('danger', 'accounting.entry.flash.invalid_token');

            return $back;
        }

        if ($this->transactions->count(['bankAccount' => $account]) > 0) {
            $session->getFlashBag()->add('warning', 'accounting.bank.delete.kept');

            return $back;
        }

        $this->entityManager->remove($account);
        $this->entityManager->flush();
        $session->getFlashBag()->add('success', 'accounting.bank.flash.account_deleted');

        return new RedirectResponse($this->router->generate('_accounting_bank'));
    }
}
