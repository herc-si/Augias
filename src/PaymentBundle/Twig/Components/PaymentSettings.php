<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\PaymentBundle\Twig\Components;

use Augias\CoreBundle\Response\FlashResponse;
use Augias\PaymentBundle\Entity\PaymentMethod;
use Augias\PaymentBundle\Exception\InvalidGatewayException;
use Augias\PaymentBundle\Factory\PaymentFactories;
use Augias\PaymentBundle\Form\Type\PaymentMethodType;
use Augias\PaymentBundle\Gateway\ConnectionTest;
use Augias\PaymentBundle\Gateway\GatewayInfo;
use Augias\PaymentBundle\Gateway\GatewayMetadataProvider;
use Augias\PaymentBundle\Repository\PaymentMethodRepository;
use Augias\PaymentBundle\Stripe\StripeConnector;
use Augias\PaymentBundle\Stripe\StripeGatewayFactory;
use Augias\SaasBundle\Feature\Feature;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Ulid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;
use function assert;
use function is_array;
use function is_scalar;
use function trim;

/**
 * @see \Augias\PaymentBundle\Tests\Twig\Components\PaymentSettingsTest
 */
#[AsLiveComponent]
final class PaymentSettings extends AbstractController
{
    use DefaultActionTrait;
    use ComponentWithFormTrait;

    public function __construct(
        private readonly PaymentFactories $factories,
        private readonly PaymentMethodRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
        private readonly GatewayMetadataProvider $metadata,
        private readonly FeatureGate $featureGate,
        private readonly ConnectionTest $connectionTest,
        private readonly StripeConnector $stripeConnector,
    ) {
    }

    #[LiveProp(writable: true, updateFromParent: true, url: true)]
    public string $method = '';

    #[LiveProp(writable: true)]
    public ?bool $showDeleteConfirmation = false;

    /**
     * The company has a Stripe key of its own and wants to type it, rather
     * than connect an account.
     */
    #[LiveProp]
    public bool $ownStripeKey = false;

    /**
     * What the last « Test the connection » found: level, message, parameters.
     *
     * @var array{level: string, message: string, parameters: array<string, string>}|null
     */
    #[LiveProp]
    public ?array $connectionTestResult = null;

    #[ExposeInTemplate]
    public function canTestConnection(): bool
    {
        return $this->connectionTest->supports($this->paymentMethod()->getFactoryName());
    }

    /**
     * Checks the keys as typed, saved or not, with the provider: nothing is
     * saved, and nothing is created there (14/12/2026).
     */
    #[LiveAction]
    public function testConnection(): void
    {
        if (! $this->featureGate->isEnabled(Feature::OnlinePayments->value)) {
            throw $this->createAccessDeniedException('Online payments are not available on the current plan.');
        }

        $factory = (string) $this->paymentMethod()->getFactoryName();
        $typed = is_array($this->formValues['config'] ?? null) ? $this->formValues['config'] : [];

        // A secret left empty is the one saved, as on saving.
        foreach (PaymentMethodType::savedSecrets($this->getForm()) as $name => $value) {
            if (! is_scalar($typed[$name] ?? null) || trim((string) $typed[$name]) === '') {
                $typed[$name] = $value;
            }
        }

        $this->connectionTestResult = $this->connectionTest->run($factory, [...($this->paymentMethod()->getConfig() ?? []), ...$typed])->toArray();
    }

    /**
     * Where the company stands with the Stripe account it opens from Augias:
     * offered, connected already (on another method), waiting on Stripe or
     * ready. Null when that is not what this screen is about.
     */
    #[ExposeInTemplate]
    public function stripeConnect(): ?string
    {
        $method = $this->paymentMethod();

        if ($method->getFactoryName() !== StripeGatewayFactory::NAME) {
            return null;
        }

        if (StripeConnector::accountOf($method) !== null) {
            return StripeConnector::isReady($method) ? 'ready' : 'pending';
        }

        if ($this->ownStripeKey || ! $this->stripeConnector->isAvailable()) {
            return null;
        }

        // The account could not be opened: the method waits for another try.
        if ($method->getGatewayName() === StripeConnector::GATEWAY_NAME) {
            return 'offered';
        }

        if ($method->getId() instanceof Ulid) {
            return null;
        }

        $connected = $this->stripeConnector->method();

        return $connected instanceof PaymentMethod && StripeConnector::accountOf($connected) !== null ? 'elsewhere' : 'offered';
    }

    #[ExposeInTemplate]
    public function stripeConnectIsLive(): bool
    {
        return $this->stripeConnector->isLive();
    }

    #[LiveAction]
    public function useOwnStripeKey(): void
    {
        $this->ownStripeKey = true;
    }

    #[ExposeInTemplate]
    public function paymentMethod(): PaymentMethod
    {
        $paymentMethod = $this->repository->findOneBy(['gatewayName' => $this->method]);

        if (! $paymentMethod instanceof PaymentMethod) {
            try {
                $paymentMethod = new PaymentMethod();
                $paymentMethod->setFactoryName($this->factories->getFactory($this->method));
                $paymentMethod->setInternal($this->factories->isOffline($this->method));
            } catch (InvalidGatewayException) {
                throw $this->createNotFoundException(sprintf('Payment gateway "%s" not found', $this->method));
            }
        }

        return $paymentMethod;
    }

    /**
     * Presentation metadata (display name, icon, setup instructions, …) for the
     * gateway being configured. New setups resolve by the gateway type name
     * (e.g. "stripe_checkout"); saved methods fall back to their Payum factory.
     */
    #[ExposeInTemplate]
    public function gatewayInfo(): GatewayInfo
    {
        $info = $this->metadata->find($this->method);

        if ($info instanceof GatewayInfo) {
            return $info;
        }

        return $this->metadata->get($this->paymentMethod()->getFactoryName() ?? $this->method);
    }

    /**
     * @throws Exception
     * @return FormInterface<mixed>
     */
    protected function instantiateForm(): FormInterface
    {
        $paymentMethod = $this->paymentMethod();
        $factory = $paymentMethod->getFactoryName();

        try {
            // By the gateway first, then by the factory: a saved method is
            // named after its label, and Stripe Checkout's factory is not
            // named after its gateway (augias_stripe).
            $config = $this->factories->getForm($paymentMethod->getGatewayName() ?? $this->method) ?? $this->factories->getFormForFactory((string) $factory);
        } catch (InvalidGatewayException) {
            throw $this->createNotFoundException(sprintf('Payment gateway form for "%s" not found', $factory));
        }

        // A connected account has no key to type, and its id is not the
        // user's to change.
        if (StripeConnector::accountOf($paymentMethod) !== null) {
            $config = null;
        }

        return $this->createForm(
            PaymentMethodType::class,
            $paymentMethod,
            [
                // No "internal only" switch: offline methods always are, and
                // an online gateway is there for clients to pay with.
                'config' => $config,
            ]
        );
    }

    #[LiveAction]
    public function save(): Response
    {
        // The settings page is gated, but a live action can be posted to
        // without it: the gate belongs here too.
        if (! $this->featureGate->isEnabled(Feature::OnlinePayments->value)) {
            throw $this->createAccessDeniedException('Online payments are not available on the current plan.');
        }

        $this->submitForm();
        $form = $this->getForm();
        // If form is not valid, redirect back to show validation errors
        if (! $form->isValid()) {
            $session = $this->requestStack->getSession();
            assert($session instanceof Session);

            $session->getFlashBag()->add(FlashResponse::FLASH_ERROR, 'Please correct the validation errors');

            return $this->redirectToRoute('_payment_settings_index', ['selectedGateway' => $this->method]);
        }

        /** @var PaymentMethod $paymentMethod */
        $paymentMethod = $form->getData();
        // Only set gateway name for new payment methods
        if ($paymentMethod->getId() === null) {
            $gatewayName = new AsciiSlugger()
                ->slug($paymentMethod->getName())
                ->lower()
                ->toString();

            // Validate gateway name to prevent XSS - only allow alphanumeric, hyphens, and underscores
            if (! preg_match('/^[a-z0-9_-]+$/', $gatewayName)) {
                $session = $this->requestStack->getSession();
                assert($session instanceof Session);

                $session->getFlashBag()->add(FlashResponse::FLASH_ERROR, 'Invalid gateway name format');

                return $this->redirectToRoute('_payment_settings_index', ['selectedGateway' => $this->method]);
            }

            $paymentMethod->setGatewayName($gatewayName);
        }

        // Not before Stripe takes cards for it: the clients would be sent to
        // a payment page that cannot open.
        if (StripeConnector::accountOf($paymentMethod) !== null && ! StripeConnector::isReady($paymentMethod)) {
            $paymentMethod->setEnabled(false);
        }

        $this->entityManager->persist($paymentMethod);
        $this->entityManager->flush();

        $session = $this->requestStack->getSession();
        assert($session instanceof Session);
        $session->getFlashBag()->add(FlashResponse::FLASH_SUCCESS, 'payment.method.updated');
        return $this->redirectToRoute('_payment_settings_index');
    }

    /**
     * A method a payment was made with stays: it says how the invoice was paid.
     */
    #[ExposeInTemplate]
    public function hasPayments(): bool
    {
        return count($this->paymentMethod()->getPayments()) > 0;
    }

    #[LiveAction]
    public function showDeleteConfirmation(): void
    {
        $this->showDeleteConfirmation = true;
    }

    #[LiveAction]
    public function cancelDelete(): void
    {
        $this->showDeleteConfirmation = false;
    }

    #[LiveAction]
    public function confirmDelete(): Response
    {
        $session = $this->requestStack->getSession();
        assert($session instanceof Session);
        $paymentMethod = $this->paymentMethod();
        // Check if the payment method exists in the database
        if (! $paymentMethod->getId() instanceof Ulid) {
            $session->getFlashBag()->add(FlashResponse::FLASH_ERROR, 'Payment method does not exist');

            return $this->redirectToRoute('_payment_settings_index');
        }

        if ($this->hasPayments()) {
            $session->getFlashBag()->add(FlashResponse::FLASH_ERROR, 'payment.settings.delete_used');

            return $this->redirectToRoute('_payment_settings_index');
        }

        $this->repository->delete($paymentMethod);
        $session->getFlashBag()->add(FlashResponse::FLASH_INFO, 'payment.settings.deleted');
        return $this->redirectToRoute('_payment_settings_index');
    }
}
