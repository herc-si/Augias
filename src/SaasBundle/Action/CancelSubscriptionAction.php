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

namespace Augias\SaasBundle\Action;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\SaasBundle\Payment\Stripe\SubscriptionCancellation;
use Augias\SaasBundle\Payment\SubscriptionCancellationNotifier;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use function in_array;

/**
 * The owner ends the company's subscription from Augias: the terms promise
 * it from the account (art. 8), and the Stripe portal only changes the card.
 * It ends with the period paid, without refund; until then it can be resumed
 * from the billing page.
 *
 * Shown first with the day it ends and what follows (the data kept ninety
 * days, then deleted after the closure archive), then done on confirmation.
 *
 * @see \Augias\SaasBundle\Tests\Functional\CancelSubscriptionTest
 */
final class CancelSubscriptionAction extends AbstractController
{
    public function __construct(
        private readonly SubscriptionRepositoryInterface $subscriptions,
        private readonly SubscriptionCancellation $cancellation,
        private readonly CompanyRepository $companyRepository,
        private readonly CompanySelector $companySelector,
        private readonly TranslatorInterface $translator,
        private readonly SubscriptionCancellationNotifier $notifier,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $company = $this->currentCompany();
        $subscription = $company instanceof Company ? $this->subscriptions->findOneBy(['subscriber' => $company]) : null;

        if (! $company instanceof Company || ! $subscription instanceof Subscription || ! self::canBeCancelled($subscription) || ! $this->cancellation->applies($subscription)) {
            return $this->redirectToRoute('billing_index');
        }

        $user = $this->getUser();
        if (! $user instanceof User || CompanyRole::Owner !== $user->getMembership($company)?->getRole()) {
            $this->addFlash('error', 'saas.cancel.owner_only');

            return $this->redirectToRoute('billing_index');
        }

        if (! $request->isMethod('POST')) {
            return $this->render('@AugiasSaas/subscription/cancel_confirm.html.twig', [
                'subscription' => $subscription,
                'company' => $company,
            ]);
        }

        if (! $this->isCsrfTokenValid('cancel_subscription', (string) $request->request->get('_token', ''))) {
            $this->addFlash('error', 'saas.flash.invalid_token');

            return $this->redirectToRoute('billing_index');
        }

        try {
            $endsAt = $this->cancellation->atPeriodEnd($subscription) ?? $subscription->getEndDate();
            $this->notifier->cancelled($company, $endsAt);
            $this->addFlash('success', $this->translator->trans('saas.cancel.flash.done', [
                '%date%' => $endsAt->format('d/m/Y'),
            ]));
        } catch (PaymentIntegrationException $e) {
            $this->addFlash('error', $this->translator->trans('saas.cancel.flash.failed', ['%error%' => $e->getMessage()]));
        }

        return $this->redirectToRoute('billing_index');
    }

    /**
     * Paid for, or subscribed during the trial, and not cancelled already.
     */
    public static function canBeCancelled(Subscription $subscription): bool
    {
        return $subscription->isExternallyBilled()
            && in_array($subscription->getStatus(), [SubscriptionStatus::ACTIVE, SubscriptionStatus::TRIAL, SubscriptionStatus::PAST_DUE], true);
    }

    private function currentCompany(): ?Company
    {
        $companyId = $this->companySelector->getCompany();

        return $companyId instanceof Ulid ? $this->companyRepository->find($companyId) : null;
    }
}
