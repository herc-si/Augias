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
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Action\CreditNote\Send;
use Augias\InvoiceBundle\Email\CreditNoteEmail;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\CreditNoteLine;
use Augias\InvoiceBundle\Enum\CreditNoteStatus;
use Augias\InvoiceBundle\Enum\CreditReason;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Test\Factory\CreditNoteFactory;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\UserBundle\Entity\User;
use PHPUnit\Framework\Attributes\Group;
use SensitiveParameter;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Browser\Test\HasBrowser;
use function assert;

/**
 * The credit note screens end to end. The unit tests prove the document and the
 * numbering behave; this proves the pages actually render and that the one rule
 * that matters — an issued credit note stops being editable — holds at the URL,
 * not merely in the buttons.
 */
#[Group('functional')]
final class CreditNoteFlowTest extends WebTestCase
{
    use DoctrineTestTrait;
    use EnsureApplicationInstalled;
    use HasBrowser;

    private ?Client $client = null;

    public function testListsCreditNotes(): void
    {
        CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'creditNoteId' => 'AV-0001-2026',
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes')
            ->assertSuccessful()
            ->assertSeeIn('body', 'AV-0001-2026');
    }

    public function testOpensAnEmptyForm(): void
    {
        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes/create')
            ->assertSuccessful();
    }

    /**
     * Reached from an invoice, the form arrives with that invoice's lines
     * already mirrored — re-typing them is how the two documents drift apart.
     */
    public function testOpensPreFilledFromAnInvoice(): void
    {
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'subject' => 'Annual licence 2026',
            'lines' => [
                new \Augias\InvoiceBundle\Entity\Line()
                    ->setDescription('Annual licence')
                    ->setPrice(9900)
                    ->setQty(1)
                    ->updateTotal(),
            ],
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes/create/' . $invoice->getId())
            ->assertSuccessful()
            ->assertSeeIn('body', 'Annual licence')
            // It takes back that invoice's work: the same subject.
            ->assertFieldEquals('credit_note[subject]', 'Annual licence 2026');
    }

    /**
     * The discount carried over from the invoice is printed: without it the
     * subtotal and the tax did not add up to the amount (25/12/2026).
     */
    public function testShowsTheDiscountItCarries(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'creditNoteId' => 'AV-0002-2026',
            'discount' => new Discount()->setType(Discount::TYPE_PERCENTAGE)->setValue(15.0),
            'lines' => [
                new CreditNoteLine()
                    ->setDescription('Lamp')
                    ->setPrice(7990)
                    ->setQty(1)
                    ->updateTotal(),
            ],
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes/view/' . $creditNote->getId())
            ->assertSuccessful()
            ->assertSeeIn('.totals-row-discount', '(15%)')
            ->assertSeeIn('.totals-row-discount', '11.99');
    }

    /**
     * Settling an issued credit note offers what is left of it.
     */
    public function testOffersWhatIsLeftToSettle(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'creditNoteId' => 'AV-0003-2026',
            'status' => CreditNoteStatus::Issued,
            'discount' => new Discount(),
            'lines' => [
                new CreditNoteLine()
                    ->setDescription('Lamp')
                    ->setPrice(7990)
                    ->setQty(1)
                    ->updateTotal(),
            ],
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes/view/' . $creditNote->getId())
            ->assertSuccessful()
            ->assertFieldEquals('credit_note_allocation[amount]', '79.90');
    }

    /**
     * Opened from an invoice, the totals are there before anything is touched:
     * they used to read zero until the first change on the form.
     */
    public function testOpensWithItsTotalsWorkedOut(): void
    {
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => InvoiceStatus::Pending,
            'discount' => new Discount(),
            'lines' => [
                new \Augias\InvoiceBundle\Entity\Line()
                    ->setDescription('Annual licence')
                    ->setPrice(9900)
                    ->setQty(1)
                    ->updateTotal(),
            ],
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes/create/' . $invoice->getId())
            ->assertSuccessful()
            ->assertSeeIn('.totals-row-total .totals-value', '99.00');
    }

    /**
     * An issued invoice is corrected by a credit note, never withdrawn, so its
     * page has to lead to one: the credit note form, this invoice mirrored.
     */
    public function testAnIssuedInvoiceLeadsToACreditNote(): void
    {
        foreach ([InvoiceStatus::Pending, InvoiceStatus::Overdue, InvoiceStatus::Paid] as $status) {
            $invoice = InvoiceFactory::createOne([
                'company' => $this->company,
                'client' => $this->client(),
                'status' => $status,
            ]);

            $this->browser()
                ->actingAs($this->createUser('credit-notes-' . $status->value . '@example.com'))
                ->visit('/invoices/view/' . $invoice->getId())
                ->assertSuccessful()
                ->assertElementAttributeContains('#invoice-credit-note', 'href', '/invoices/credit-notes/create/' . $invoice->getId());
        }
    }

    /**
     * A refused edit lands on the invoice, not on the list: the message says
     * to raise a credit note, and the way to raise one is on that page.
     */
    public function testARefusedEditLandsOnTheInvoice(): void
    {
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => InvoiceStatus::Paid,
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->interceptRedirects()
            ->visit('/invoices/edit/' . $invoice->getId())
            ->assertRedirectedTo('/invoices/view/' . $invoice->getId());
    }

    /**
     * A draft has not been issued: it is edited or cancelled, not credited.
     */
    public function testADraftOffersNoCreditNote(): void
    {
        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => InvoiceStatus::Draft,
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/view/' . $invoice->getId())
            ->assertSuccessful()
            ->assertNotSeeElement('#invoice-credit-note');
    }

    /**
     * A credit note left over from another invoice is used where the invoice
     * is settled, the payment page: one button, and the invoice is paid.
     */
    public function testUsesTheClientsCreditNotesFromTheInvoicePage(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Draft,
            'discount' => new Discount(),
            'lines' => [new CreditNoteLine()->setDescription('Remboursement')->setPrice(5_000)->setQty(1)->updateTotal()],
        ]);
        $workflow = self::getContainer()->get(\Symfony\Component\Workflow\Registry::class)->get($creditNote, 'credit_note');
        $workflow->apply($creditNote, \Augias\InvoiceBundle\Model\CreditNoteGraph::TRANSITION_ISSUE);
        $this->em->flush();

        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => InvoiceStatus::Pending,
            'discount' => new Discount(),
            'lines' => [new \Augias\InvoiceBundle\Entity\Line()->setDescription('Service')->setPrice(5_000)->setQty(1)->updateTotal()],
        ]);
        $invoice->setBalance(5_000);
        $this->em->flush();

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/payments/create/' . $invoice->getUuid())
            ->assertSuccessful()
            ->assertSeeElement('#payment-apply-credit-notes')
            ->click('#payment-apply-credit-notes')
            ->assertSuccessful()
            ->assertOn('/invoices/view/' . $invoice->getId());

        $this->em->clear();
        $reloaded = $this->em->find(\Augias\InvoiceBundle\Entity\Invoice::class, $invoice->getId());
        self::assertSame(InvoiceStatus::Paid, $reloaded?->getStatus());
    }

    /**
     * Rémi's case: 50 of credit notes on a 100 invoice. The credit notes are
     * used, and the payment page comes back for the 50 still owed.
     */
    public function testUsingCreditNotesThatCoverPartOfTheInvoiceComesBackToPayTheRest(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Draft,
            'discount' => new Discount(),
            'lines' => [new CreditNoteLine()->setDescription('Remboursement')->setPrice(5_000)->setQty(1)->updateTotal()],
        ]);
        $workflow = self::getContainer()->get(\Symfony\Component\Workflow\Registry::class)->get($creditNote, 'credit_note');
        $workflow->apply($creditNote, \Augias\InvoiceBundle\Model\CreditNoteGraph::TRANSITION_ISSUE);
        $this->em->flush();

        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => InvoiceStatus::Pending,
            'discount' => new Discount(),
            'lines' => [new \Augias\InvoiceBundle\Entity\Line()->setDescription('Service')->setPrice(10_000)->setQty(1)->updateTotal()],
        ]);
        $invoice->setBalance(10_000);
        $this->em->flush();

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/payments/create/' . $invoice->getUuid())
            ->click('#payment-apply-credit-notes')
            ->assertSuccessful()
            ->assertOn('/payments/create/' . $invoice->getUuid())
            ->assertNotSeeElement('#payment-apply-credit-notes')
            ->assertSeeIn('.totals-row-balance', '50.00');
    }

    /**
     * Credit that comes from a credit note is not paid with the "Credit"
     * method: that left the credit note open, to be refunded a second time.
     */
    public function testRefusesToPayWithCreditThatComesFromCreditNotes(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Draft,
            'discount' => new Discount(),
            'lines' => [new CreditNoteLine()->setDescription('Remboursement')->setPrice(5_000)->setQty(1)->updateTotal()],
        ]);
        $workflow = self::getContainer()->get(\Symfony\Component\Workflow\Registry::class)->get($creditNote, 'credit_note');
        $workflow->apply($creditNote, \Augias\InvoiceBundle\Model\CreditNoteGraph::TRANSITION_ISSUE);
        $this->em->flush();

        // Every company has one, set up with the company.
        $method = $this->em->getRepository(\Augias\PaymentBundle\Entity\PaymentMethod::class)
            ->findOneBy(['gatewayName' => \Augias\PaymentBundle\Entity\PaymentMethod::GATEWAY_CREDIT]);
        self::assertNotNull($method);
        $method->setEnabled(true);

        $invoice = InvoiceFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => InvoiceStatus::Pending,
            'discount' => new Discount(),
            'lines' => [new \Augias\InvoiceBundle\Entity\Line()->setDescription('Service')->setPrice(10_000)->setQty(1)->updateTotal()],
        ]);
        $invoice->setBalance(10_000);
        $this->em->flush();

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/payments/create/' . $invoice->getUuid())
            ->selectFieldOption('payment[payment_method]', (string) $method->getId())
            ->fillField('payment[amount]', '50')
            ->click('.btn-pay')
            ->assertSuccessful()
            ->assertSee('This credit comes from credit notes');

        $this->em->clear();
        $reloaded = $this->em->find(\Augias\InvoiceBundle\Entity\Invoice::class, $invoice->getId());
        self::assertCount(0, $reloaded?->getPayments() ?? []);
    }

    public function testShowsACreditNote(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'creditNoteId' => 'AV-0007-2026',
            'reason' => CreditReason::Return,
            'lines' => [
                new CreditNoteLine()
                    ->setDescription('Returned licence')
                    ->setPrice(9900)
                    ->setQty(1)
                    ->updateTotal(),
            ],
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes/view/' . $creditNote->getId())
            ->assertSuccessful()
            ->assertSeeIn('body', 'AV-0007-2026')
            ->assertSeeIn('body', 'Returned licence');
    }

    public function testLetsADraftBeEdited(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Draft,
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes/edit/' . $creditNote->getId())
            ->assertSuccessful();
    }

    /**
     * The button is hidden, but the URL is reachable by hand — which is the
     * only reason this assertion is worth making.
     */
    public function testRefusesToEditAnIssuedCreditNote(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Issued,
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->interceptRedirects()
            ->visit('/invoices/credit-notes/edit/' . $creditNote->getId())
            ->assertRedirectedTo('/invoices/credit-notes/view/' . $creditNote->getId());
    }

    public function testIssuingFixesTheDocument(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Draft,
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->interceptRedirects()
            ->visit('/invoices/credit-notes/action/issue/' . $creditNote->getId())
            ->assertRedirectedTo('/invoices/credit-notes/view/' . $creditNote->getId());

        $this->em->clear();

        $reloaded = $this->em->find(CreditNote::class, $creditNote->getId());

        self::assertInstanceOf(CreditNote::class, $reloaded);
        self::assertSame(CreditNoteStatus::Issued, $reloaded->getStatus());
        self::assertNotNull($reloaded->getIssuedAt());
    }

    /**
     * Sending reached the mailer with no recipient at all: nothing put the
     * credit note's contacts on the message, and the mailer refused it with a
     * 500 once the credit note was already issued.
     */
    public function testSendsTheCreditNoteToItsContacts(): void
    {
        $contact = ContactFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'email' => 'accounts@example.com',
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
        ]);

        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Draft,
            'users' => [$contact],
        ]);

        $response = self::getContainer()->get(Send::class)(Request::create('/'), $creditNote);

        self::assertStringEndsWith('/invoices/credit-notes/view/' . $creditNote->getId(), (string) $response->getTargetUrl());

        // Each message is logged once queued and once handed to the transport.
        $sent = [];

        foreach (self::getMailerEvents() as $event) {
            $message = $event->getMessage();

            if (! $event->isQueued() && $message instanceof CreditNoteEmail) {
                $sent[] = $message;
            }
        }

        self::assertCount(1, $sent);
        self::assertEquals([new Address('accounts@example.com', 'Ada Lovelace')], $sent[0]->getTo());
        self::assertCount(1, $sent[0]->getAttachments());

        // The title had no translation in the email domain: subscribers got
        // "credit_note.title" as the heading (Rémi, 23/11/2026).
        $html = (string) $sent[0]->getHtmlBody();
        self::assertStringNotContainsString('credit_note.', $html);
        self::assertStringNotContainsString('billing.', $html);
    }

    /**
     * The client's own page is where someone asks "what has this client been
     * credited", so the tab has to be there — and only once there is something
     * behind it.
     */
    public function testShowsTheCreditNotesTabOnTheClientPage(): void
    {
        // Before the browser boots: it starts a kernel of its own, and a client
        // created afterwards lands with no company on its credit row.
        $client = $this->client();

        $browser = $this->browser()->actingAs($this->createUser());

        $browser
            ->visit('/clients/view/' . $client->getId())
            ->assertSuccessful()
            ->assertElementCount('#credit-notes-tab', 0);

        CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'creditNoteId' => 'AV-0042-2026',
        ]);

        $browser
            ->visit('/clients/view/' . $client->getId())
            ->assertSuccessful()
            ->assertElementCount('#credit-notes-tab', 1)
            ->assertSeeIn('#credit-notes-tab', 'Credit Notes');
    }

    /**
     * The settlement panel is the whole point of the document page once the
     * credit note is out: it is where a refund or an offset gets written down.
     */
    /**
     * The refusal says how much is left the way the page writes amounts: it
     * showed « has only 9900 left to allocate », in cents (27/12/2026).
     */
    public function testTooMuchIsRefusedWithTheAmountLeft(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Issued,
            'discount' => new Discount(),
            'lines' => [new CreditNoteLine()->setDescription('Returned licence')->setPrice(9900)->setQty(1)->updateTotal()],
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/invoices/credit-notes/view/' . $creditNote->getId())
            ->fillField('credit_note_allocation[amount]', '500.00')
            ->selectFieldOption('credit_note_allocation[kind]', 'refund')
            ->click('Record')
            ->assertSee('Only €99.00 is left to use on credit note ' . $creditNote->getCreditNoteId());
    }

    public function testRecordsARefundFromTheDocumentPage(): void
    {
        $creditNote = CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Issued,
            'discount' => new Discount(),
            'lines' => [
                new CreditNoteLine()
                    ->setDescription('Returned licence')
                    ->setPrice(9900)
                    ->setQty(1)
                    ->updateTotal(),
            ],
        ]);

        $this->browser()
            ->actingAs($this->createUser())
            ->interceptRedirects()
            ->visit('/invoices/credit-notes/view/' . $creditNote->getId())
            ->assertSuccessful()
            ->fillField('credit_note_allocation[amount]', '99.00')
            ->selectFieldOption('credit_note_allocation[kind]', 'refund')
            ->click('Record')
            ->assertRedirectedTo('/invoices/credit-notes/view/' . $creditNote->getId());

        $this->em->clear();

        $reloaded = $this->em->find(CreditNote::class, $creditNote->getId());

        self::assertInstanceOf(CreditNote::class, $reloaded);
        self::assertCount(1, $reloaded->getAllocations());
        self::assertSame('9900', (string) $reloaded->getAllocations()->first()->getAmount());

        // Using it up in one go settles it.
        self::assertSame(CreditNoteStatus::Settled, $reloaded->getStatus());
    }

    /**
     * Created on demand rather than in setUp(): the company this belongs to is
     * installed by a #[Before] hook, and ordering the two reliably is not worth
     * the trouble when a lazy accessor says the same thing.
     */
    /**
     * The tile reaches the page it was written for.
     *
     * Its own test proves the numbers and the markup; this proves the part
     * neither of them can — that the widget registers, that the resolver puts
     * it in the top zone for a user who has never customised anything, and that
     * it appears at all once a credit note has been issued.
     */
    public function testTheCreditTileAppearsOnTheDashboardOnceACreditNoteIsIssued(): void
    {
        $this->browser()
            ->actingAs($this->createUser())
            ->visit('/dashboard')
            ->assertSuccessful()
            ->assertNotSeeElement('[data-widget-id="credit_notes_total"]');

        CreditNoteFactory::createOne([
            'company' => $this->company,
            'client' => $this->client(),
            'status' => CreditNoteStatus::Issued,
        ]);

        $this->browser()
            ->actingAs($this->createUser('credit-tile@example.com'))
            ->visit('/dashboard')
            ->assertSuccessful()
            ->assertSeeElement('[data-widget-id="credit_notes_total"][data-widget-width="quarter"]');
    }

    private function client(): Client
    {
        // Pinned: ClientFactory leaves the currency to Faker, which happily
        // produces codes moneyphp has never heard of (ANG, demonetised) and
        // ones with a different subunit, and these tests both render money and
        // type an amount in major units.
        return $this->client ??= ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
    }

    private function createUser(string $email = 'credit-notes@example.com', #[SensitiveParameter] string $password = 'password'): User
    {
        // Looked up through this test's own manager: the company is installed
        // by a #[Before] hook, and the instance it left behind is detached from
        // the manager the browser boots with. Handing Doctrine the detached one
        // makes it try to persist the company a second time.
        $company = $this->em->find(Company::class, $this->company->getId());
        assert($company instanceof Company);

        $user = new User();
        $user->setEmail($email);
        $user->setEnabled(true);
        $user->setVerified(true);
        $user->addCompany($company);

        $passwordHasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($passwordHasher->hashPassword($user, $password));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
