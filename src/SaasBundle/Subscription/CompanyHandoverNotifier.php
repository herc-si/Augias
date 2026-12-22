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

namespace Augias\SaasBundle\Subscription;

use Augias\CoreBundle\Company\CompanyClosureNotifier;
use Augias\CoreBundle\Entity\Company;
use Augias\SaasBundle\EventSubscriber\PlatformSenderListener;
use Augias\UserBundle\Entity\User;
use DateTimeInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_diff;
use function array_values;
use function rtrim;

/**
 * Tells the new owner until when the agency pays, the former one and the other
 * administrators that the company was taken over, and all of them that their
 * agency stopped.
 */
final readonly class CompanyHandoverNotifier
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

    public function handedOver(Company $company, User $owner, DateTimeInterface $endsAt): void
    {
        $this->send($company, [(string) $owner->getEmail()], 'handed_over', ['date' => $endsAt]);
    }

    /**
     * Any administrator may take the company over, so the others are told who
     * did: the first to click becomes its owner (Rémi, 22/12/2026).
     */
    public function takenOver(Company $company, User $formerOwner, User $owner): void
    {
        $context = ['new_owner' => (string) $owner->getEmail()];
        $others = array_diff($this->closureNotifier->recipients($company), [(string) $formerOwner->getEmail(), (string) $owner->getEmail()]);

        $this->send($company, [(string) $formerOwner->getEmail()], 'taken_over', $context);
        $this->send($company, array_values($others), 'taken_over_by_another', $context);
    }

    /**
     * The agency's subscription is over: those who run the company may take
     * it over until this date without losing access.
     */
    public function agencyStopped(Company $company, DateTimeInterface $worksUntil): void
    {
        $this->send($company, $this->closureNotifier->recipients($company), 'agency_stopped', ['date' => $worksUntil]);
    }

    /**
     * @param list<string>         $to
     * @param array<string, mixed> $context
     */
    private function send(Company $company, array $to, string $what, array $context): void
    {
        if ($to === []) {
            return;
        }

        $name = (string) $company->getName();
        $email = new TemplatedEmail()
            ->to(...$to)
            ->subject($this->translator->trans('saas.handover.' . $what . '.subject', ['%company%' => $name], 'email'))
            ->htmlTemplate('@AugiasSaas/Email/company_handover.html.twig')
            ->textTemplate('@AugiasSaas/Email/company_handover.txt.twig')
            ->context([
                'what' => $what,
                'company_name' => $name,
                'date' => null,
                'new_owner' => '',
                'subscription_url' => rtrim((string) $this->applicationUrl, '/') . $this->router->generate('billing_index'),
                ...$context,
            ]);
        $email->getHeaders()->addTextHeader(PlatformSenderListener::PLATFORM_HEADER, '1');

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Could not announce a company changing hands.', ['exception' => $e, 'company' => (string) $company->getId()]);
        }
    }
}
