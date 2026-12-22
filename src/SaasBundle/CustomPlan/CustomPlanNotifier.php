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

namespace Augias\SaasBundle\CustomPlan;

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
 * Tells a company's owners the plan made for them: how many companies, the
 * price, and from when it is charged.
 *
 * Sent from the operator console, whose host is not the application's: the
 * link is built on AUGIAS_APPLICATION_URL.
 */
// Public: the operator console, which is not part of Augias, calls it.
#[Autoconfigure(public: true)]
final readonly class CustomPlanNotifier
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
    public function notify(CustomPlanChange $change): int
    {
        $sent = 0;

        foreach ($this->owners($change) as $owner) {
            $email = new TemplatedEmail()
                ->to(Address::create((string) $owner->getUser()->getEmail()))
                ->subject($this->translator->trans('saas.custom_plan.subject', ['%companies%' => $change->companies], 'email'))
                ->htmlTemplate('@AugiasSaas/Email/custom_plan.html.twig')
                ->textTemplate('@AugiasSaas/Email/custom_plan.txt.twig')
                ->context([
                    'change' => $change,
                    'company_name' => $change->company->getName(),
                    'subscription_url' => rtrim((string) $this->applicationUrl, '/') . $this->router->generate('billing_index'),
                ]);
            $email->getHeaders()->addTextHeader(PlatformSenderListener::PLATFORM_HEADER, '1');

            try {
                $this->mailer->send($email);
                ++$sent;
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('Could not tell an owner about the plan made for their company.', ['exception' => $e, 'company' => (string) $change->company->getId()]);
            }
        }

        return $sent;
    }

    /**
     * Read with the company filter off: the console has no company open.
     *
     * @return list<Membership>
     */
    private function owners(CustomPlanChange $change): array
    {
        $filters = $this->entityManager->getFilters();
        $wasEnabled = $filters->isEnabled('company');

        if ($wasEnabled) {
            $filters->disable('company');
        }

        try {
            return $this->memberships->ownersOf($change->company);
        } finally {
            if ($wasEnabled) {
                $filters->enable('company');
            }
        }
    }
}
