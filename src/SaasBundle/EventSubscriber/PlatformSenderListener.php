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

namespace Augias\SaasBundle\EventSubscriber;

use Augias\CoreBundle\Company\CompanySelectorInterface;
use Augias\MailerBundle\Factory\MailerConfigFactory;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Repository\MembershipRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Ulid;
use function array_filter;
use function array_map;
use function array_values;
use function sprintf;
use function str_ends_with;
use function strcasecmp;
use function strtolower;
use function trim;

/**
 * Sends from the hosted service's own address, with the company's in
 * Reply-To.
 *
 * EmailFromListener puts the company's address in From. Sent from the hosted
 * service's servers, that fails DMARC on the company's domain and lands in
 * spam, or is rejected. The recipient still sees the company's name, and a
 * reply still reaches the company.
 *
 * The name reads "<company> via Augias", so the recipient knows both who
 * wrote and what sent it. A message sent outside any company — a sign-in
 * code, a password reset, a command run by cron — reads as the service
 * itself. Without a company selected, the address EmailFromListener set is
 * no company's in particular (the settings query is not filtered and returns
 * the first row), so it is dropped rather than put in Reply-To.
 *
 * A company that has not set its sender — the sign-up does not ask for it,
 * so it is the placeholder — is answered at its contact address, or else at
 * its owners': the recipient's reply went to the platform (recette du
 * 21/12/2026).
 *
 * A company that set up its own sending service keeps its address: that
 * service is the one entitled to sign for its domain.
 *
 * @see \Augias\SaasBundle\Tests\EventSubscriber\PlatformSenderListenerTest
 */
final readonly class PlatformSenderListener implements EventSubscriberInterface
{
    /**
     * Set on a message the service sends in its own name while a company is
     * selected — the onboarding emails, which read the company's activity:
     * sent as the company, the subscriber got "<their company> via Augias",
     * replying to themselves (Rémi, 26/11/2026). Removed before sending.
     */
    public const string PLATFORM_HEADER = 'X-Augias-Platform';

    public function __construct(
        private SystemConfig $config,
        private CompanySelectorInterface $companySelector,
        private MembershipRepository $memberships,
        #[Autowire(env: 'AUGIAS_SAAS_MAIL_FROM')]
        private string $platformAddress,
        #[Autowire(env: 'AUGIAS_SAAS_MAIL_NAME')]
        private string $platformName,
    ) {
    }

    public function __invoke(MessageEvent $event): void
    {
        $message = $event->getMessage();

        if (! $message instanceof Email || '' === $this->platformAddress) {
            return;
        }

        $fromPlatform = $message->getHeaders()->has(self::PLATFORM_HEADER);
        $message->getHeaders()->remove(self::PLATFORM_HEADER);

        $company = $fromPlatform ? null : $this->companySelector->getCompany();
        $inCompany = $company instanceof Ulid;

        if ($inCompany && null !== $this->config->get(MailerConfigFactory::CONFIG_KEY)) {
            return;
        }

        $from = $inCompany ? $message->getFrom() : [];

        $replyTo = array_values(array_filter($from, $this->reachable(...)));
        $companyName = ($from[0] ?? null)?->getName() ?? '';

        if ([] === $replyTo && [] === $message->getReplyTo() && $company instanceof Ulid) {
            $replyTo = array_values(array_filter(
                array_map(
                    static fn (string $email): Address => new Address($email, $companyName),
                    $this->fallbackAddresses($company),
                ),
                $this->reachable(...),
            ));
        }

        if ([] !== $replyTo && [] === $message->getReplyTo()) {
            $message->replyTo(...$replyTo);
        }

        $name = '' === $companyName ? $this->platformName : sprintf('%s via Augias', $companyName);

        $message->from(new Address($this->platformAddress, $name));
        $event->getEnvelope()->setSender(new Address($this->platformAddress));
    }

    /**
     * Where a reply can go when the company's sender is not set: its contact
     * address, or else its owners'.
     *
     * @return list<string>
     */
    private function fallbackAddresses(Ulid $company): array
    {
        $contact = trim((string) $this->config->get('system/company/contact_details/email'));

        return '' !== $contact ? [$contact] : $this->memberships->ownerEmails($company);
    }

    /**
     * Nobody reads replies sent to the platform itself, nor to the
     * placeholder a company gets until it sets its own (RFC 2606 domain).
     */
    private function reachable(Address $address): bool
    {
        return 0 !== strcasecmp($address->getAddress(), $this->platformAddress)
            && ! str_ends_with(strtolower($address->getAddress()), '.example');
    }

    public static function getSubscribedEvents(): array
    {
        // After EmailFromListener (-256), which sets the company's address.
        return [
            MessageEvent::class => ['__invoke', -512],
        ];
    }
}
