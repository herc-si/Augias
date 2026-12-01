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

namespace Augias\SaasBundle\Payment;

use Augias\CoreBundle\Company\CompanyClosureNotifier;
use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\EventSubscriber\PlatformSenderListener;
use DateTimeInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_map;
use function rtrim;

/**
 * The acknowledgement of a cancellation, and of a cancellation called off
 * (Rémi, 01/12/2026: nothing was sent, Stripe sends nothing either). To those
 * who run the company, as the closure e-mails are.
 *
 * @see \Augias\SaasBundle\Tests\Functional\CancelSubscriptionTest
 */
final readonly class SubscriptionCancellationNotifier
{
    public function __construct(
        private CompanyClosureNotifier $closureNotifier,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $router,
        private LoggerInterface $logger,
        #[Autowire(env: 'default::AUGIAS_APPLICATION_URL')]
        private ?string $applicationUrl = null,
    ) {
    }

    public function cancelled(Company $company, DateTimeInterface $endsAt): void
    {
        $this->send($company, 'cancelled', $endsAt);
    }

    public function resumed(Company $company, DateTimeInterface $renewsAt): void
    {
        $this->send($company, 'resumed', $renewsAt);
    }

    private function send(Company $company, string $what, DateTimeInterface $date): void
    {
        $recipients = $this->closureNotifier->recipients($company);

        if ($recipients === []) {
            return;
        }

        $name = (string) $company->getName();
        $email = new TemplatedEmail()
            ->to(...array_map(static fn (string $address): Address => new Address($address), $recipients))
            ->subject($this->translator->trans('saas.cancellation.' . $what . '.subject', ['%company%' => $name], 'email'))
            ->htmlTemplate('@AugiasSaas/Email/subscription_' . $what . '.html.twig')
            ->textTemplate('@AugiasSaas/Email/subscription_' . $what . '.txt.twig')
            ->context([
                'company_name' => $name,
                'date' => $date,
                'subscription_url' => rtrim((string) $this->applicationUrl, '/') . $this->router->generate('billing_index'),
            ]);
        $email->getHeaders()->addTextHeader(PlatformSenderListener::PLATFORM_HEADER, '1');

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Could not acknowledge a subscription cancelled or resumed.', ['exception' => $e, 'company' => (string) $company->getId()]);
        }
    }
}
