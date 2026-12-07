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

namespace Augias\InvoiceBundle\Tests\Functional;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Test\Factory\UserFactory;
use Carbon\CarbonImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

/**
 * An invoice without a contact could not be emailed though its client had
 * one, and nothing on its page gave the link to pay it (test instance,
 * 07/12/2026).
 */
#[CoversNothing]
final class InvoiceRecipientsTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $browser;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();

        $this->browser = self::createClient();
        $this->browser->disableReboot();

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $this->browser->loginUser($user);
    }

    public function testItIsSentToTheClientsContactsNamedBeforehand(): void
    {
        $invoice = $this->invoice($this->clientWithContact());

        $crawler = $this->browser->request('GET', '/invoices/view/' . $invoice->getId());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('compta@example.org', $crawler->filter('#send-invoice-modal')->text());
        self::assertStringContainsString('compta@example.org', $crawler->filter('#send-reminder-modal')->text());
        // The banner's button names them too, rather than sending at once.
        self::assertCount(1, $crawler->filter('[data-test="not-sent-banner"] a[data-bs-target="#send-invoice-modal"]'));

        $this->browser->request('GET', (string) $crawler->filter('#send-invoice-modal a.btn-primary')->attr('href'));

        $this->assertEmailedTo('compta@example.org');
        self::assertSame(['compta@example.org'], $this->savedContacts($invoice));
    }

    public function testTheReminderGoesToThemToo(): void
    {
        $invoice = $this->invoice($this->clientWithContact(), InvoiceStatus::Overdue);

        $crawler = $this->browser->request('GET', '/invoices/view/' . $invoice->getId());
        $this->browser->submit($crawler->filter('#send-reminder-modal form')->form());

        $this->assertEmailedTo('compta@example.org');
    }

    public function testItsOwnContactsComeFirst(): void
    {
        $client = $this->clientWithContact();
        $chosen = ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'chosen@example.org']);
        $invoice = $this->invoice($client, users: [$chosen]);

        $this->browser->request('GET', '/invoices/action/send/' . $invoice->getId());

        $this->assertEmailedTo('chosen@example.org');
    }

    public function testNobodyToSendItToIsSaid(): void
    {
        $invoice = $this->invoice(ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'contacts' => []]));

        $crawler = $this->browser->request('GET', '/invoices/view/' . $invoice->getId());
        self::assertStringContainsString('This client has no contact with an email address', $crawler->filter('#send-invoice-modal')->text());
        self::assertCount(0, $crawler->filter('#send-reminder-modal'));

        $this->browser->request('GET', '/invoices/action/send/' . $invoice->getId());
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{InvoiceStatus, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'draft' => [InvoiceStatus::Draft, false];
        yield 'pending' => [InvoiceStatus::Pending, true];
        yield 'overdue' => [InvoiceStatus::Overdue, true];
        yield 'paid' => [InvoiceStatus::Paid, true];
        yield 'cancelled' => [InvoiceStatus::Cancelled, false];
    }

    #[DataProvider('statuses')]
    public function testTheClientLinkIsOfferedOnceIssued(InvoiceStatus $status, bool $offered): void
    {
        $invoice = $this->invoice($this->clientWithContact(), $status);

        $button = $this->browser->request('GET', '/invoices/view/' . $invoice->getId())->filter('[data-test="copy-client-link"]');

        self::assertCount($offered ? 1 : 0, $button);

        if ($offered) {
            self::assertStringEndsWith('/view/invoice/' . $invoice->getUuid(), (string) $button->attr('data-copy-link-url-value'));
            self::assertStringStartsWith('http', (string) $button->attr('data-copy-link-url-value'));
        }
    }

    private function assertEmailedTo(string $address): void
    {
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertCount(1, $email->getTo());
        self::assertSame($address, $email->getTo()[0]->getAddress());
    }

    /**
     * @return list<string|null>
     */
    private function savedContacts(Invoice $invoice): array
    {
        $entityManager = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();
        $saved = $entityManager->find(Invoice::class, $invoice->getId());
        self::assertInstanceOf(Invoice::class, $saved);

        $emails = [];

        foreach ($saved->getUsers() as $contact) {
            $emails[] = $contact->getEmail();
        }

        return $emails;
    }

    private function clientWithContact(): Client
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'contacts' => []]);
        $client->addContact(ContactFactory::createOne(['client' => $client, 'company' => $this->company, 'email' => 'compta@example.org']));

        return $client;
    }

    /**
     * @param list<object> $users
     */
    private function invoice(Client $client, InvoiceStatus $status = InvoiceStatus::Pending, array $users = []): Invoice
    {
        return InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => $status,
            'archived' => null,
            'users' => $users,
            'invoiceDate' => CarbonImmutable::parse('2026-12-01'),
            'due' => CarbonImmutable::parse('2026-12-31'),
            'lines' => [new Line()->setDescription('Mission')->setPrice(10000)->setQty(1)->updateTotal()],
        ]);
    }
}
