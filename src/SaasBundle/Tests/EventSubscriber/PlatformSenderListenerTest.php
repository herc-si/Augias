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

namespace Augias\SaasBundle\Tests\EventSubscriber;

use Augias\CoreBundle\Company\CompanySelectorInterface;
use Augias\CoreBundle\Listener\EmailFromListener;
use Augias\MailerBundle\Factory\MailerConfigFactory;
use Augias\SaasBundle\EventSubscriber\PlatformSenderListener;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Repository\MembershipRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Ulid;

#[CoversClass(PlatformSenderListener::class)]
final class PlatformSenderListenerTest extends TestCase
{
    private const string PLATFORM = 'augias@herc-si.fr';

    private const string PLATFORM_NAME = 'Augias by HERC SI';

    public function testTheCompanyAddressMovesToReplyTo(): void
    {
        $message = new Email()->from(new Address('contact@acme.fr', 'Acme SARL'))->to('client@example.org');
        $envelope = $this->send($message);

        self::assertEquals([new Address(self::PLATFORM, 'Acme SARL via Augias')], $message->getFrom());
        self::assertEquals([new Address('contact@acme.fr', 'Acme SARL')], $message->getReplyTo());
        self::assertSame(self::PLATFORM, $envelope->getSender()->getAddress());
    }

    public function testAReplyToAlreadySetIsKept(): void
    {
        $message = new Email()->from('contact@acme.fr')->replyTo('compta@acme.fr')->to('client@example.org');
        $this->send($message);

        self::assertEquals([new Address('compta@acme.fr')], $message->getReplyTo());
        self::assertSame(self::PLATFORM, $message->getFrom()[0]->getAddress());
    }

    public function testNoReplyToThePlaceholderOrThePlatform(): void
    {
        foreach (['no-reply@augias.example', self::PLATFORM] as $address) {
            $message = new Email()->from($address)->to('client@example.org');
            $this->send($message);

            self::assertSame([], $message->getReplyTo(), $address);
            self::assertSame(self::PLATFORM, $message->getFrom()[0]->getAddress());
        }
    }

    /**
     * The sign-up does not ask for the company's sender: with the
     * placeholder, a client's reply went to the platform (recette du
     * 21/12/2026). Its contact address is answered instead.
     */
    public function testWithThePlaceholderTheReplyGoesToTheContactAddress(): void
    {
        $message = new Email()->from(new Address('no-reply@augias.example', 'Plomberie Martin'))->to('client@example.org');
        $this->send($message, contact: 'contact@plomberie-martin.fr', owners: ['jean@martin.fr']);

        self::assertEquals([new Address('contact@plomberie-martin.fr', 'Plomberie Martin')], $message->getReplyTo());
        self::assertEquals([new Address(self::PLATFORM, 'Plomberie Martin via Augias')], $message->getFrom());
    }

    public function testWithoutAContactAddressTheReplyGoesToTheOwners(): void
    {
        $message = new Email()->from(new Address('no-reply@augias.example', 'Plomberie Martin'))->to('client@example.org');
        $this->send($message, owners: ['jean@martin.fr', 'marie@martin.fr']);

        self::assertEquals(
            [new Address('jean@martin.fr', 'Plomberie Martin'), new Address('marie@martin.fr', 'Plomberie Martin')],
            $message->getReplyTo(),
        );
    }

    public function testOutsideACompanyNoOwnerIsAnswered(): void
    {
        $message = new Email()->from('no-reply@augias.example')->to('someone@example.org');
        $this->send($message, inCompany: false, owners: ['jean@martin.fr']);

        self::assertSame([], $message->getReplyTo());
    }

    public function testAMessageWithoutFromStillLeavesFromThePlatform(): void
    {
        $message = new Email()->to('client@example.org')->text('x');
        $envelope = new Envelope(new Address('no-reply@localhost'), [new Address('client@example.org')]);
        $this->listener(null)(new MessageEvent($message, $envelope, 'smtp'));

        self::assertEquals([new Address(self::PLATFORM, self::PLATFORM_NAME)], $message->getFrom());
        self::assertSame([], $message->getReplyTo());
    }

    public function testACompanyWithItsOwnSendingServiceKeepsItsAddress(): void
    {
        $message = new Email()->from('contact@acme.fr')->to('client@example.org');
        $envelope = $this->send($message, '{"provider": "Amazon SES", "config": {}}');

        self::assertEquals([new Address('contact@acme.fr')], $message->getFrom());
        self::assertSame([], $message->getReplyTo());
        self::assertSame('contact@acme.fr', $envelope->getSender()->getAddress());
    }

    public function testACompanyWithoutANameSendsUnderTheServiceName(): void
    {
        $message = new Email()->from('contact@acme.fr')->to('client@example.org');
        $this->send($message);

        self::assertEquals([new Address(self::PLATFORM, self::PLATFORM_NAME)], $message->getFrom());
        self::assertEquals([new Address('contact@acme.fr')], $message->getReplyTo());
    }

    public function testOutsideACompanyTheMessageIsTheServiceItself(): void
    {
        // Without a company selected, EmailFromListener read the settings of whichever
        // company came first: neither its name nor its address belongs on this message.
        $message = new Email()->from(new Address('contact@acme.fr', 'Acme SARL'))->to('someone@example.org');
        $envelope = $this->send($message, null, false);

        self::assertEquals([new Address(self::PLATFORM, self::PLATFORM_NAME)], $message->getFrom());
        self::assertSame([], $message->getReplyTo());
        self::assertSame(self::PLATFORM, $envelope->getSender()->getAddress());
    }

    /**
     * An onboarding email is the service writing to the subscriber, though
     * it reads their company: not "<their company> via Augias", replying to
     * themselves (Rémi, 26/11/2026).
     */
    public function testAMessageOfTheServiceItselfIgnoresTheCompanySelected(): void
    {
        $message = new Email()->from(new Address('contact@acme.fr', 'Acme SARL'))->to('jo@acme.fr');
        $message->getHeaders()->addTextHeader(PlatformSenderListener::PLATFORM_HEADER, '1');
        $this->send($message, 'smtp://acme');

        self::assertEquals([new Address(self::PLATFORM, self::PLATFORM_NAME)], $message->getFrom());
        self::assertSame([], $message->getReplyTo());
        self::assertFalse($message->getHeaders()->has(PlatformSenderListener::PLATFORM_HEADER));
    }

    public function testOutsideACompanyNoCompanysSendingServiceIsHonoured(): void
    {
        $message = new Email()->from('contact@acme.fr')->to('someone@example.org');
        $this->send($message, '{"provider": "Amazon SES", "config": {}}', false);

        self::assertSame(self::PLATFORM, $message->getFrom()[0]->getAddress());
    }

    public function testItRunsAfterTheListenerThatSetsTheCompanyAddress(): void
    {
        self::assertLessThan(
            EmailFromListener::getSubscribedEvents()[MessageEvent::class][1],
            PlatformSenderListener::getSubscribedEvents()[MessageEvent::class][1],
        );
    }

    /**
     * @param list<string> $owners
     */
    private function send(Email $message, ?string $provider = null, bool $inCompany = true, ?string $contact = null, array $owners = []): Envelope
    {
        $envelope = Envelope::create($message);
        $this->listener($provider, $inCompany, $contact, $owners)(new MessageEvent($message, $envelope, 'smtp'));

        return $envelope;
    }

    /**
     * @param list<string> $owners
     */
    private function listener(?string $provider, bool $inCompany = true, ?string $contact = null, array $owners = []): PlatformSenderListener
    {
        $config = $this->createStub(SystemConfig::class);
        $config->method('get')->willReturnCallback(
            static fn (string $key): ?string => match ($key) {
                MailerConfigFactory::CONFIG_KEY => $provider,
                'system/company/contact_details/email' => $contact,
                default => null,
            },
        );

        $companySelector = $this->createStub(CompanySelectorInterface::class);
        $companySelector->method('getCompany')->willReturn($inCompany ? new Ulid() : null);

        $memberships = $this->createStub(MembershipRepository::class);
        $memberships->method('ownerEmails')->willReturn($owners);

        return new PlatformSenderListener($config, $companySelector, $memberships, self::PLATFORM, self::PLATFORM_NAME);
    }
}
