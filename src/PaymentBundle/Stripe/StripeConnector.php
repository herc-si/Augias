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

namespace Augias\PaymentBundle\Stripe;

use Augias\CoreBundle\Entity\Company;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Repository\PaymentMethodRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The card payments of a company through the Stripe account it opens from
 * Augias: a payment method that holds the account's id instead of a key.
 *
 * The method stays off until Stripe says the account takes cards, so that no
 * client is sent to a payment page that cannot open.
 *
 * @see \Augias\PaymentBundle\Tests\Functional\StripeConnectTest
 */
final readonly class StripeConnector
{
    public const string CONFIG_ACCOUNT = 'connected_account';

    /** '1' once the account takes cards; absent before. */
    public const string CONFIG_READY = 'connected_ready';

    public const string GATEWAY_NAME = 'stripe_connect';

    public function __construct(
        private StripeConnectClient $client,
        private PaymentMethodRepository $methods,
        private EntityManagerInterface $entityManager,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->client->isAvailable();
    }

    public function isLive(): bool
    {
        return $this->client->isLive();
    }

    /**
     * The current company's connected method, if it has one.
     */
    public function method(): ?PaymentMethod
    {
        return $this->methods->findOneBy(['gatewayName' => self::GATEWAY_NAME]);
    }

    public static function accountOf(PaymentMethod $method): ?string
    {
        $account = $method->getConfig()[self::CONFIG_ACCOUNT] ?? null;

        return $account === '' ? null : $account;
    }

    public static function isReady(PaymentMethod $method): bool
    {
        return self::accountOf($method) !== null && ($method->getConfig()[self::CONFIG_READY] ?? null) === '1';
    }

    /**
     * Opens the company's account at Stripe, or takes up the one already
     * opened, and gives the address of Stripe's page to go on to.
     *
     * @throws StripeConnectException
     */
    public function start(Company $company): string
    {
        $method = $this->method();

        if (! $method instanceof PaymentMethod) {
            $method = new PaymentMethod();
            $method->setName($this->translator->trans('payment.stripe_connect.method_name'))
                ->setGatewayName(self::GATEWAY_NAME)
                ->setFactoryName(StripeGatewayFactory::NAME)
                ->setInternal(false)
                ->setEnabled(false);
            $method->setCompany($company);
            $this->entityManager->persist($method);
            $this->entityManager->flush();
        }

        if (self::accountOf($method) === null) {
            // The method's id makes a second click, or a try after an answer
            // lost on the way, come back to the same account.
            $account = $this->client->createAccount('augias-connect-' . $method->getId());
            $method->setConfig([self::CONFIG_ACCOUNT => $account]);
            $this->entityManager->flush();
        }

        return $this->onboardingUrl($method);
    }

    /**
     * @throws StripeConnectException
     */
    public function onboardingUrl(PaymentMethod $method): string
    {
        return $this->client->onboardingUrl(
            (string) self::accountOf($method),
            $this->urlGenerator->generate('_payment_stripe_connect_return', [], UrlGeneratorInterface::ABSOLUTE_URL),
            $this->urlGenerator->generate('_payment_stripe_connect_resume', [], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    /**
     * @throws StripeConnectException
     */
    public function dashboardUrl(PaymentMethod $method): string
    {
        return $this->client->dashboardUrl(
            (string) self::accountOf($method),
            $this->urlGenerator->generate('_payment_stripe_connect_dashboard', [], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    /**
     * Asks Stripe where the account stands. The first time it takes cards,
     * the method is turned on; later, on or off is the company's choice. An
     * account that no longer takes them turns it off.
     *
     * @throws StripeConnectException
     */
    public function refresh(PaymentMethod $method): bool
    {
        $account = (string) self::accountOf($method);
        $wasReady = self::isReady($method);
        $ready = $this->client->takesCards($account);

        if ($ready !== $wasReady) {
            $method->setConfig($ready ? [self::CONFIG_ACCOUNT => $account, self::CONFIG_READY => '1'] : [self::CONFIG_ACCOUNT => $account]);
            $method->setEnabled($ready);
            $this->entityManager->flush();
        }

        return $ready;
    }
}
