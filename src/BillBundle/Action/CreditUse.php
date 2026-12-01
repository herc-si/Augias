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
use Augias\BillBundle\Enum\BillCreditKind;
use Augias\BillBundle\Form\Type\BillCreditUseType;
use Augias\BillBundle\Manager\BillCreditManager;
use Augias\BillBundle\Repository\BillRepository;
use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use DateTimeImmutable;
use InvalidArgumentException;
use Money\Currency;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * Sets what is left of a supplier's credit note against one of their
 * purchases, or records the supplier paying it back — from the credit
 * note's page. The form is shown there ({@see self::form()}); this only
 * takes it in.
 *
 * @see \Augias\BillBundle\Tests\Action\CreditUseTest
 */
final readonly class CreditUse
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private BillRepository $bills,
        private BillCreditManager $credits,
        private RouterInterface $router,
    ) {
    }

    public function __invoke(Request $request, Bill $bill): RedirectResponse
    {
        $back = new RedirectResponse($this->router->generate('_bills_view', ['id' => $bill->getId()]));

        if (! $bill->isCreditNote()) {
            return $back;
        }

        $form = $this->form($bill);
        $form->handleRequest($request);

        if (! $form->isSubmitted()) {
            return $back;
        }

        if (! $form->isValid()) {
            $this->flash($request, 'danger', 'bill.credit.error.amount');

            return $back;
        }

        /** @var array{kind: BillCreditKind, bill: ?Bill, amount: BigNumber, allocatedOn: DateTimeImmutable, notes: ?string} $data */
        $data = $form->getData();

        try {
            if (BillCreditKind::Offset === $data['kind']) {
                if (! $data['bill'] instanceof Bill) {
                    throw new InvalidArgumentException('bill.credit.error.no_purchase');
                }

                $this->credits->offset($bill, $data['bill'], $data['amount'], $data['allocatedOn'], $data['notes']);
            } else {
                $this->credits->refund($bill, $data['amount'], $data['allocatedOn'], $data['notes']);
            }
        } catch (InvalidArgumentException $exception) {
            $this->flash($request, 'danger', $exception->getMessage());

            return $back;
        }

        $this->flash($request, 'success', BillCreditKind::Offset === $data['kind'] ? 'bill.credit.flash.offset' : 'bill.credit.flash.refund');

        return $back;
    }

    /**
     * @return FormInterface<array<string, mixed>>
     */
    public function form(Bill $creditNote): FormInterface
    {
        return $this->formFactory->create(BillCreditUseType::class, null, [
            'action' => $this->router->generate('_bills_credit_use', ['id' => $creditNote->getId()]),
            'currency' => new Currency($creditNote->getCurrencyCode()),
            'purchases' => $this->bills->findOpenPurchasesFrom($creditNote),
            'amount' => BigInteger::of($creditNote->getBalance()->getAmount()),
        ]);
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
