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

namespace Augias\SaasBundle\Gift;

use Augias\SaasBundle\Entity\GiftedTime;
use Augias\SaasBundle\EventSubscriber\PlatformSenderListener;
use Augias\UserBundle\Entity\Membership;
use Augias\UserBundle\Repository\MembershipRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use function rtrim;

/**
 * Tells a company's owners the time they were offered, and why.
 *
 * Sent from the operator console, whose host is not the application's: the
 * link is built on AUGIAS_APPLICATION_URL, as the console's other links to
 * the customer's side are.
 */
// Public: the operator console, which is not part of Augias, calls it.
#[Autoconfigure(public: true)]
final readonly class GiftedTimeNotifier
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MembershipRepository $memberships,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $router,
        private LoggerInterface $logger,
        #[Autowire(env: 'default::AUGIAS_APPLICATION_URL')]
        private ?string $applicationUrl = null,
    ) {
    }

    /**
     * @return int how many owners were written to
     */
    public function notify(GiftedTime $gift): int
    {
        $sent = 0;
        $link = rtrim((string) $this->applicationUrl, '/') . $this->router->generate('billing_index');
        $duration = $this->translator->trans('saas.gift.duration.' . $gift->getUnit()->value, ['%count%' => $gift->getAmount()], 'email');

        foreach ($this->owners($gift) as $owner) {
            $email = new TemplatedEmail()
                ->to(Address::create((string) $owner->getUser()->getEmail()))
                ->subject($this->translator->trans('saas.gift.subject', ['%duration%' => $duration], 'email'))
                ->htmlTemplate('@AugiasSaas/Email/gifted_time.html.twig')
                ->textTemplate('@AugiasSaas/Email/gifted_time.txt.twig')
                ->context([
                    'gift' => $gift,
                    'company_name' => $gift->getCompany()->getName(),
                    'duration' => $duration,
                    'subscription_url' => $link,
                ]);
            $email->getHeaders()->addTextHeader(PlatformSenderListener::PLATFORM_HEADER, '1');

            try {
                $this->mailer->send($email);
                ++$sent;
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('Could not tell an owner about the time offered to their company.', ['exception' => $e, 'gift' => $gift->getId()->toBase58()]);
            }
        }

        return $sent;
    }

    /**
     * Read with the company filter off: the console has no company open, and
     * the gift names the one it is about.
     *
     * @return list<Membership>
     */
    private function owners(GiftedTime $gift): array
    {
        $filters = $this->entityManager->getFilters();
        $wasEnabled = $filters->isEnabled('company');

        if ($wasEnabled) {
            $filters->disable('company');
        }

        try {
            return $this->memberships->ownersOf($gift->getCompany());
        } finally {
            if ($wasEnabled) {
                $filters->enable('company');
            }
        }
    }
}
