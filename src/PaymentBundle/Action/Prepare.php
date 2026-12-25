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

namespace Augias\PaymentBundle\Action;

use const FILTER_VALIDATE_BOOLEAN;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Company\DocumentLanguage;
use Augias\CoreBundle\Company\PublicDocumentLocator;
use Augias\CoreBundle\Contracts\CashRegisterGateInterface;
use Augias\CoreBundle\Response\FlashResponse;
use Augias\CoreBundle\Traits\SaveableTrait;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Model\Graph;
use Augias\InvoiceBundle\Service\CreditNoteApplier;
use Augias\PaymentBundle\Entity\Payment;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Enum\PaymentStatus;
use Augias\PaymentBundle\Event\PaymentCompleteEvent;
use Augias\PaymentBundle\Event\PaymentEvents;
use Augias\PaymentBundle\Form\Type\PaymentType;
use Augias\PaymentBundle\Repository\PaymentMethodRepository;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Generator;
use Payum\Core\Payum;
use Payum\Core\Registry\RegistryInterface;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Workflow\WorkflowInterface;
use function array_map;
use function filter_var;
use function in_array;

// @TODO: Refactor this class to make it cleaner
/**
 * @see \Augias\PaymentBundle\Tests\Action\PrepareTest
 */
final class Prepare
{
    use SaveableTrait;

    /**
     * @param Payum $payum
     */
    public function __construct(
        private readonly WorkflowInterface $invoiceStateMachine,
        private readonly PaymentMethodRepository $paymentMethodRepository,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly FormFactoryInterface $formFactory,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly RegistryInterface $payum,
        private readonly RouterInterface $router,
        private readonly CompanySelector $companySelector,
        private readonly PublicDocumentLocator $documents,
        private readonly CashRegisterGateInterface $cashRegister,
        private readonly DocumentLanguage $language,
        private readonly ?CreditNoteApplier $creditNoteApplier = null,
    ) {
    }

    /**
     * @return array{form: FormView, invoice: Invoice, internal: array<int, string>}|Response|null
     */
    #[Template('@AugiasPayment/Payment/create.html.twig')]
    public function __invoke(Request $request, string $uuid): array | Response | null
    {
        $working = $this->companySelector->getCompany();
        $invoice = $this->documents->find(Invoice::class, $uuid);

        if (! $invoice instanceof Invoice) {
            throw new NotFoundHttpException();
        }

        // Paying from inside the app is for the invoice's own company: signed
        // in to another one, this is the client's page like for anyone else.
        try {
            $isAuthenticated = $working?->equals($invoice->getCompany()->getId()) === true
                && $this->authorization->isGranted('IS_AUTHENTICATED_REMEMBERED');
        } catch (AuthenticationCredentialsNotFoundException) {
            $isAuthenticated = false;
        }

        if (! $isAuthenticated) {
            $this->language->speak($invoice->getCompany());
        }

        if (! $this->invoiceStateMachine->can($invoice, Graph::TRANSITION_PAY)) {
            $route = $isAuthenticated
                ? $this->router->generate('_invoices_view', ['id' => $invoice->getId()])
                : $this->router->generate('_view_invoice_external', ['uuid' => $invoice->getUuid()]);

            return new class($route) extends RedirectResponse implements FlashResponse {
                public function __construct(
                    string $route
                ) {
                    parent::__construct($route);
                }

                public function getFlash(): Generator
                {
                    yield self::FLASH_DANGER => 'payment.create.exception.invoice_cannot_be_paid';
                }
            };
        }

        $this->companySelector->switchCompany($invoice->getCompany()->getId());

        // Recorded by a user, the payment of a private customer must go
        // straight into the books (see CashRegisterGateInterface). A customer
        // paying online is not turned away: the money is theirs to send.
        if ($isAuthenticated && $this->cashRegister->refusesPaymentFrom($invoice->getCompany(), $invoice->getClient())) {
            $route = $this->router->generate('_invoices_view', ['id' => $invoice->getId()]);

            return new class($route) extends RedirectResponse implements FlashResponse {
                public function getFlash(): Generator
                {
                    yield self::FLASH_DANGER => 'payment.create.exception.books_required';
                }
            };
        }

        if ($this->paymentMethodRepository->getTotalMethodsConfigured($isAuthenticated) < 1) {
            $url = $isAuthenticated
                ? $this->router->generate('_invoices_view', ['id' => $invoice->getId()])
                : $this->router->generate('_view_invoice_external', ['uuid' => $invoice->getUuid()]);

            return new class($url) extends RedirectResponse implements FlashResponse {
                public function getFlash(): Generator
                {
                    yield self::FLASH_DANGER => 'payment.create.exception.no_payment_methods';
                }
            };
        }

        $preferredChoices = $this->paymentMethodRepository->findBy(['gatewayName' => PaymentMethod::GATEWAY_CREDIT]);

        $offlinePaymentGateways = array_map(
            static fn (PaymentMethod $paymentMethod) => $paymentMethod->getGatewayName(),
            $this->paymentMethodRepository->findBy(['factoryName' => 'offline'])
        );

        $form = $this->formFactory->create(
            PaymentType::class,
            [
                'amount' => $invoice->getBalance(),
            ],
            [
                // The internal form (untick "process online", enter the date
                // the money came in) is for the invoice's own company only.
                // Signed in to another one, unticking it marked the invoice
                // paid without going through the gateway.
                'user' => $isAuthenticated ? $this->getUser() : null,
                'currency' => $invoice->getClient()->getCurrency(),
                'preferred_choices' => $preferredChoices,
            ]
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $amount = BigNumber::of($data['amount']);

            /** @var PaymentMethod $paymentMethod */
            $paymentMethod = $data['payment_method'];

            if (! $isAuthenticated && $paymentMethod->isInternal()) {
                throw new AccessDeniedHttpException();
            }

            $paymentName = $paymentMethod->getGatewayName();

            // @TODO: credit should be a gateway on it's own
            if (PaymentMethod::GATEWAY_CREDIT === $paymentName) {
                $clientCredit = $invoice->getClient()->getCredit()->getValue();

                // Credit that comes from credit notes is used through them
                // ("Utiliser les avoirs"), so the credit note records what it
                // paid and cannot also be refunded. Only the rest of the
                // client's credit can be paid with here.
                $fromCreditNotes = BigNumber::of($this->availableCreditNotes($invoice, true));
                $plainCredit = BigNumber::of($clientCredit)->toBigDecimal()->minus($fromCreditNotes);

                $invalid = '';
                if ($fromCreditNotes->isPositive() && $amount->isGreaterThan($plainCredit)) {
                    $invalid = 'payment.create.exception.use_credit_notes';
                } elseif ($amount->isGreaterThan($clientCredit)) {
                    $invalid = 'payment.create.exception.not_enough_credit';
                } elseif ($amount->isGreaterThan($invoice->getBalance())) {
                    $invalid = 'payment.create.exception.amount_exceeds_balance';
                }

                if ($invalid !== '') {
                    $session = $request->getSession();

                    if ($session instanceof Session) {
                        $session->getFlashbag()->add(FlashResponse::FLASH_DANGER, $invalid);
                    }

                    return [
                        'form' => $form->createView(),
                        'invoice' => $invoice,
                        'internal' => $offlinePaymentGateways,
                        'availableCreditNotes' => $this->availableCreditNotes($invoice, $isAuthenticated),
                    ];
                }
            }

            // An offline method (cash, transfer, credit) has nothing to capture:
            // the toggle is hidden for it, but stays ticked in the form, and
            // the detour through the gateway redated the payment to today.
            $isOffline = in_array($paymentName, $offlinePaymentGateways, true);
            $data['capture_online'] = ! $isOffline && filter_var($data['capture_online'] ?? true, FILTER_VALIDATE_BOOLEAN);

            $payment = new Payment();
            $payment->setInvoice($invoice);
            $payment->setStatus(PaymentStatus::New);
            $payment->setMethod($data['payment_method']);
            /** @var BigNumber $value */
            $value = $data['amount'];
            $payment->setTotalAmount($value->toBigDecimal()->toScale(2, RoundingMode::HalfEven)->toInt());
            $payment->setCurrencyCode($invoice->getClient()->getCurrency()->getCode());
            $payment->setDescription('');
            $payment->setClient($invoice->getClient());
            $payment->setNumber($invoice->getId()?->toString());
            // A client may have no contact (one created from the MCP server or
            // the API): the payment is recorded all the same, without an address.
            $contact = $invoice->getClient()->getContacts()->first();
            $payment->setClientEmail($contact instanceof Contact ? $contact->getEmail() : null);
            $payment->setReference($data['reference'] ?? null);
            $payment->setNotes($data['notes'] ?? null);
            $invoice->addPayment($payment);
            $this->save($payment);

            if ($data['capture_online']) {
                $captureToken = $this->payum
                    ->getTokenFactory()
                    ->createCaptureToken(
                        $paymentName,
                        $payment,
                        '_payments_done' // the route to redirect after capture;
                    );

                return new RedirectResponse($captureToken->getTargetUrl());
            }

            $payment->setStatus(PaymentStatus::Captured);
            // Recorded by hand: dated the day the money came in, as entered.
            $payment->setCompleted($data['paid_date'] ?? Carbon::now());
            $this->save($payment);

            $event = new PaymentCompleteEvent($payment);
            $this->eventDispatcher->dispatch($event, PaymentEvents::PAYMENT_COMPLETE);

            if (($response = $event->getResponse()) instanceof Response) {
                return $response;
            }

            return new RedirectResponse(
                $isAuthenticated
                    ? $this->router->generate('_payments_index')
                    : $this->router->generate('_view_invoice_external', ['uuid' => $invoice->getUuid()])
            );
        }

        return [
            'form' => $form->createView(),
            'invoice' => $invoice,
            'internal' => $offlinePaymentGateways,
            'availableCreditNotes' => $this->availableCreditNotes($invoice, $isAuthenticated),
        ];
    }

    private function getUser(): ?UserInterface
    {
        if (! ($token = $this->tokenStorage->getToken()) instanceof TokenInterface) {
            return null;
        }

        if (! is_object($user = $token->getUser())) {
            return null;
        }

        return $user;
    }

    /**
     * What the client's open credit notes could still take off the invoice.
     * Shown to the company only: a client paying online uses none.
     */
    private function availableCreditNotes(Invoice $invoice, bool $isAuthenticated): string
    {
        $client = $invoice->getClient();

        if (! $isAuthenticated || ! $client instanceof Client || ! $this->creditNoteApplier instanceof CreditNoteApplier) {
            return '0';
        }

        return (string) $this->creditNoteApplier->available($client);
    }
}
