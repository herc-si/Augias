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

namespace Augias\ElectronicInvoicingBundle\Listener;

use Augias\CoreBundle\Company\ClosureWarning;
use Augias\CoreBundle\Company\CompanyClosureNotifier;
use Augias\CoreBundle\Company\Event\CompanyClosureDue;
use Augias\CoreBundle\Company\Event\CompanyClosureScheduled;
use Augias\CoreBundle\Company\Event\CompanyPurging;
use Augias\CoreBundle\Entity\Company;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceProviderSetting;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceReceipt;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmissionEvent;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceReceiptManagerInterface;
use Augias\ElectronicInvoicingBundle\Manager\SuperPdpStatusRefresher;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpAccessTokens;
use Augias\ElectronicInvoicingBundle\Provider\SuperPdp\SuperPdpConnector;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use function array_filter;
use function array_map;
use function array_values;
use function sprintf;

/**
 * A closing company and its electronic invoicing (Rémi, 01/12/2026).
 *
 * The company's SUPER PDP account is its own: it outlives the company here,
 * and its address in the national directory keeps receiving invoices. So:
 *
 * - Before the closure is confirmed, the dialog says what becomes of the
 *   account (ClosureWarning), and once asked for, those who run the company are told what
 *   becomes of their account and how to keep receiving: use it directly on
 *   SUPER PDP, attach it to other software, or have another approved
 *   platform take the address over (portability, within 5 days).
 * - On the closure date, what is still due is fetched — incoming invoices,
 *   statuses — and if it brings anything newer than the closure archive, the
 *   archive is made again (CompanyClosure).
 * - Before the company is deleted, the connection is revoked at SUPER PDP,
 *   which ends the link to HERC SI's subscription.
 *
 * @see \Augias\ElectronicInvoicingBundle\Tests\Listener\CompanyClosureListenerTest
 */
final readonly class CompanyClosureListener implements ClosureWarning
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ElectronicInvoiceReceiptManagerInterface $receipts,
        private SuperPdpStatusRefresher $statuses,
        private SuperPdpConnector $connector,
        private CompanyClosureNotifier $notifier,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Told in the closure dialog too, before the owner confirms.
     */
    public function warningFor(Company $company, string $occasion = ClosureWarning::CLOSURE): ?array
    {
        if ($this->connections($company) === []) {
            return null;
        }

        return ['template' => '@AugiasElectronicInvoicing/Closure/_warning.html.twig', 'context' => ['occasion' => $occasion]];
    }

    #[AsEventListener]
    public function onScheduled(CompanyClosureScheduled $event): void
    {
        if ($this->connections($event->company) === []) {
            return;
        }

        $recipients = $this->notifier->recipients($event->company);

        if ($recipients === []) {
            return;
        }

        $name = (string) $event->company->getName();
        $email = new TemplatedEmail()
            ->subject($this->translator->trans('einvoicing.closure.subject', ['%company%' => $name], 'email'))
            ->htmlTemplate('@AugiasElectronicInvoicing/Email/closure.html.twig')
            ->textTemplate('@AugiasElectronicInvoicing/Email/closure.text.twig')
            ->context(['companyName' => $name, 'closesAt' => $event->company->getClosesAt()])
            ->to(...array_map(static fn (string $address): Address => new Address($address), $recipients));

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Could not tell a closing company what becomes of its electronic invoicing.', ['exception' => $e, 'company' => (string) $event->company->getId()]);
        }
    }

    #[AsEventListener]
    public function onDue(CompanyClosureDue $event): void
    {
        $company = $event->company;

        try {
            if ($this->receipts->isReceivingEnabled($company)) {
                $this->receipts->importNew($company);
            }

            $this->statuses->refreshPending($company);
        } catch (Throwable $e) {
            // What could not be fetched stays on the platform, in the
            // company's own account.
            $this->logger->error('Could not fetch what was still due for a closing company.', ['exception' => $e, 'company' => (string) $company->getId()]);
        }

        if ($this->countSince(ElectronicInvoiceReceipt::class, 'created', $company, $event) + $this->countSince(ElectronicInvoiceSubmissionEvent::class, 'occurredAt', $company, $event) > 0) {
            $event->somethingNew();
        }
    }

    #[AsEventListener]
    public function onPurging(CompanyPurging $event): void
    {
        foreach ($this->connections($event->company) as $setting) {
            $this->connector->revoke($setting);
        }
    }

    /**
     * @return list<ElectronicInvoiceProviderSetting> the company's SUPER PDP connections
     */
    private function connections(Company $company): array
    {
        $settings = $this->entityManager->getRepository(ElectronicInvoiceProviderSetting::class)->findBy(['company' => $company, 'provider' => 'super_pdp']);

        return array_values(array_filter(
            $settings,
            static fn (ElectronicInvoiceProviderSetting $setting): bool => isset($setting->getSettings()[SuperPdpAccessTokens::AUTHORIZATION]),
        ));
    }

    /**
     * @param class-string $class
     */
    private function countSince(string $class, string $field, Company $company, CompanyClosureDue $event): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(e.id)')
            ->from($class, 'e')
            ->andWhere('e.company = :company')
            ->andWhere(sprintf('e.%s > :since', $field))
            ->setParameter('company', $company->getId(), 'ulid')
            ->setParameter('since', $event->archivedAt)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
