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

namespace Augias\ElectronicInvoicingBundle\Action\SuperPdp;

use Augias\ElectronicInvoicingBundle\Action\Setup\Connect as SetupConnect;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceAccountMonitor;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\ElectronicAddressResolver;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpAccessTokens;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpApiException;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpConnectionFailed;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpConnector;
use Augias\ElectronicInvoicingBundle\Repository\ElectronicInvoiceProviderSettingRepository;
use Augias\UserBundle\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;
use function assert;
use function mb_substr;

/**
 * Where SUPER PDP sends the user back, with a code to trade for the company's
 * tokens — or with `error=access_denied` when they declined, or another error
 * when it could not open the connection.
 *
 * The address of this route is the redirect URL registered on SUPER PDP's
 * side for the application, and must not change.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Action\SuperPdp\CallbackTest
 */
final readonly class Callback
{
    public function __construct(
        private SuperPdpConnector $connector,
        private ElectronicInvoiceAccountMonitor $accountMonitor,
        private SuperPdpAccessTokens $accessTokens,
        private ElectronicAddressResolver $addressResolver,
        private ElectronicInvoiceProviderSettingRepository $settings,
        private EntityManagerInterface $entityManager,
        private RouterInterface $router,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request, #[CurrentUser] ?User $user = null): RedirectResponse
    {
        $session = $request->getSession();
        assert($session instanceof Session);
        $flashes = $session->getFlashBag();
        // Back to where the connection was started: the setup, or the setup
        // journey of a new account.
        $from = $session->remove(SetupConnect::SESSION_KEY);
        $redirect = new RedirectResponse($this->router->generate(match ($from) {
            SetupConnect::RETURN_TO_ONBOARDING => '_onboarding',
            true => '_einvoicing_setup',
            default => '_einvoicing_providers',
        }));

        $code = $request->query->getString('code');

        if ('' === $code) {
            if ('access_denied' === $request->query->getString('error')) {
                $flashes->add('warning', 'einvoicing.super_pdp.connect.denied');

                return $redirect;
            }

            $state = $request->query->getString('state');

            // Its words are only repeated for a connection started here: a
            // link could otherwise have Augias say anything.
            if (! $this->connector->isStarted($session, $state)) {
                $flashes->add('warning', 'einvoicing.super_pdp.connect.failed');

                return $redirect;
            }

            $reason = mb_substr($request->query->getString('error_description') ?: $request->query->getString('error'), 0, 200);
            $again = $this->connector->retryWithoutSiren($session, $state, $user?->getEmail());

            $this->logger->error('SUPER PDP did not open the connection: ' . $reason, ['retried_without_siren' => null !== $again]);

            if (null !== $again) {
                if (null !== $from) {
                    $session->set(SetupConnect::SESSION_KEY, $from);
                }

                return new RedirectResponse($again);
            }

            $flashes->add('warning', $reason === '' ? 'einvoicing.super_pdp.connect.failed' : $this->translator->trans('einvoicing.super_pdp.connect.failed_because', ['%reason%' => $reason]));

            return $redirect;
        }

        try {
            $setting = $this->connector->complete($session, $request->query->getString('state'), $code);
        } catch (SuperPdpConnectionFailed $e) {
            $flashes->add('danger', $e->getMessage());

            return $redirect;
        }

        // The first platform a company sets up is the one invoices go to.
        if ([] === $this->settings->findSwitchedOn()) {
            $setting->setActive(true);
        }

        // Written before anything uses them: the tokens are read back in SQL.
        $this->entityManager->flush();

        // Asked at once: the company has just been through SUPER PDP's
        // verification, and may still be waiting on it.
        $status = $this->accountMonitor->check($setting);

        $this->entityManager->flush();

        // The address the platform registered for the company, kept now: the
        // directory answers only a verified account, and a lookup that fails
        // leaves things as they were.
        if (null !== $status && $status->verification->isUsable()) {
            try {
                $this->addressResolver->resolveOwnAddress($this->accessTokens->accessToken($setting->getSettings()), $setting->getCompany());
            } catch (SuperPdpApiException) {
            }
        }

        $flashes->add('success', 'einvoicing.super_pdp.connect.connected');

        if (null !== $status && ! $status->verification->isUsable()) {
            $flashes->add('warning', $status->answered ? 'einvoicing.account.held' : 'einvoicing.account.unchecked');
        }

        return $redirect;
    }
}
