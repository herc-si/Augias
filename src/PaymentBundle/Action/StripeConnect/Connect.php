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

namespace Augias\PaymentBundle\Action\StripeConnect;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Stripe\StripeConnectException;
use Augias\PaymentBundle\Stripe\StripeConnector;
use Augias\SaasBundle\Feature\Feature;
use Augias\UserBundle\Entity\User;
use Psr\Log\LoggerInterface;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * « Connect with Stripe »: sends the user to Stripe to open the company's
 * account, or to finish opening it. Asked for by a form the first time, as it
 * creates the account; by Stripe itself when its page had expired.
 *
 * @see \Augias\PaymentBundle\Tests\Functional\StripeConnectTest
 */
final class Connect extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'stripe_connect';

    public function __construct(
        private readonly StripeConnector $connector,
        private readonly CompanyRepository $companies,
        private readonly CompanySelector $companySelector,
        private readonly FeatureGate $featureGate,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request, #[CurrentUser] User $user): Response
    {
        if (! $this->connector->isAvailable()) {
            throw $this->createNotFoundException();
        }

        if (! $this->featureGate->isEnabled(Feature::OnlinePayments->value)) {
            throw $this->createAccessDeniedException('Online payments are not available on the current plan.');
        }

        try {
            if ($request->isMethod('POST')) {
                if (! $this->isCsrfTokenValid(self::CSRF_TOKEN_ID, (string) $request->request->get('_token'))) {
                    throw new BadRequestHttpException('Invalid CSRF token.');
                }

                $company = $this->companies->find($this->companySelector->getCompany());

                if (! $company instanceof Company) {
                    throw $this->createNotFoundException();
                }

                return $this->redirect($this->connector->start($company, (string) $user->getEmail()));
            }

            $method = $this->connector->method();

            if ($method instanceof PaymentMethod && StripeConnector::accountOf($method) !== null) {
                return $this->redirect($this->connector->onboardingUrl($method));
            }
        } catch (StripeConnectException $e) {
            $this->logger->error('Stripe Connect could not be started.', ['exception' => $e]);
            $this->addFlash('danger', 'payment.stripe_connect.flash.failed');
        }

        return $this->redirectToRoute('_payment_settings_index');
    }
}
