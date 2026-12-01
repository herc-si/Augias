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
use DateTimeImmutable;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use SolidWorx\Platform\SaasBundle\Exception\PaymentIntegrationException;
use SolidWorx\Platform\SaasBundle\Repository\SubscriptionRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Calls off a cancellation while the period paid still runs: the
 * subscription renews as before.
 *
 * @see \Augias\SaasBundle\Tests\Functional\CancelSubscriptionTest
 */
final class ResumeSubscriptionAction extends AbstractController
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
        if (! $this->isCsrfTokenValid('resume_subscription', (string) $request->request->get('_token', ''))) {
            $this->addFlash('error', 'saas.flash.invalid_token');

            return $this->redirectToRoute('billing_index');
        }

        $companyId = $this->companySelector->getCompany();
        $company = $companyId instanceof Ulid ? $this->companyRepository->find($companyId) : null;
        $subscription = $company instanceof Company ? $this->subscriptions->findOneBy(['subscriber' => $company]) : null;
        $user = $this->getUser();

        if (! $company instanceof Company || ! $subscription instanceof Subscription || ! self::canBeResumed($subscription)) {
            return $this->redirectToRoute('billing_index');
        }

        if (! $user instanceof User || CompanyRole::Owner !== $user->getMembership($company)?->getRole()) {
            $this->addFlash('error', 'saas.cancel.owner_only');

            return $this->redirectToRoute('billing_index');
        }

        try {
            if ($this->cancellation->resume($subscription)) {
                // Read again from Stripe by the resumption: the next renewal.
                $this->notifier->resumed($company, $subscription->getEndDate());
                $this->addFlash('success', 'saas.cancel.flash.resumed');
            }
        } catch (PaymentIntegrationException $e) {
            $this->addFlash('error', $this->translator->trans('saas.cancel.flash.failed', ['%error%' => $e->getMessage()]));
        }

        return $this->redirectToRoute('billing_index');
    }

    public static function canBeResumed(Subscription $subscription): bool
    {
        return $subscription->isExternallyBilled()
            && $subscription->getStatus() === SubscriptionStatus::CANCELLED
            && $subscription->getEndDate() > new DateTimeImmutable();
    }
}
