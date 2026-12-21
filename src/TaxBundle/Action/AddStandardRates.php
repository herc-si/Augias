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

namespace Augias\TaxBundle\Action;

use Augias\TaxBundle\Service\StandardVatRates;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * The button of the warning a company that charges VAT sees on a new invoice
 * or quote while it has no rate: the French rates in one click, then back to
 * the document.
 *
 * @see \Augias\TaxBundle\Tests\Action\AddStandardRatesTest
 */
final readonly class AddStandardRates
{
    public const string CSRF_ID = 'standard_vat_rates';

    public function __construct(
        private StandardVatRates $rates,
        private CsrfTokenManagerInterface $csrf,
        private RouterInterface $router,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        if (! $this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, (string) $request->request->get('_token')))) {
            throw new AccessDeniedHttpException();
        }

        if ($this->rates->provideIfNone()) {
            $session = $request->getSession();

            if ($session instanceof FlashBagAwareSessionInterface) {
                $session->getFlashBag()->add('success', 'tax.standard_rates.added');
            }
        }

        return new RedirectResponse($this->back($request) ?? $this->router->generate('_tax_rates'));
    }

    /**
     * The page the button was on, from the Referer: a hidden field would hold
     * the address of the component's last re-render, not the page's. On this
     * site only.
     */
    private function back(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer');
        $prefix = $request->getSchemeAndHttpHost() . '/';

        if (! str_starts_with($referer, $prefix)) {
            return null;
        }

        return substr($referer, strlen($prefix) - 1);
    }
}
