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

namespace Augias\InvoiceBundle\Tests\Twig\Components;

use Augias\CatalogBundle\Entity\Product;
use Augias\CatalogBundle\Enum\ProductType;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\CoreBundle\Entity\Discount;
use Augias\CoreBundle\Enum\QuantityUnit;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\ElectronicInvoicingBundle\Entity\ElectronicInvoiceSubmission;
use Augias\ElectronicInvoicingBundle\Manager\ElectronicInvoiceManagerInterface;
use Augias\InvoiceBundle\DTO\InvoiceFormDTO;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Manager\InvoiceFormManager;
use Augias\InvoiceBundle\Model\Graph;
use Augias\InvoiceBundle\Twig\Components\CreateInvoice;
use Augias\SettingsBundle\SystemConfig;
use Augias\TaxBundle\Entity\Tax;
use Brick\Math\BigInteger;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Workflow\WorkflowInterface;

final class CreateInvoiceTest extends LiveComponentTest
{
    protected function setUp(): void
    {
        parent::setUp();

        // The snapshots below are about the rendered component, not about the
        // shipped numbering defaults — and one of those defaults is the current
        // year, which would put an expiry date on every snapshot. The affixes
        // are cleared so the generated id stays a bare number here; what the
        // defaults produce is covered by
        // {@see \Augias\InvoiceBundle\Tests\Config\ConfigProviderTest}.
        $config = self::getContainer()->get(SystemConfig::class);
        $config->set('invoice/id_generation/id_prefix', '');
        $config->set('invoice/id_generation/id_suffix', '');
    }

    public function testCreateInvoice(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    /**
     * The draft button goes through the component, which still asked for a
     * contact (recette, 22/12/2026); issuing does ask for one.
     */
    #[TestWith(['saveDraft', true])]
    #[TestWith(['savePublish', false])]
    public function testOnlyADraftIsSavedWithoutAContact(string $action, bool $saved): void
    {
        $dto = new InvoiceFormDTO();
        $dto->client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'contacts' => []]);
        $dto->invoiceDate = CarbonImmutable::parse('2026-12-22');
        $dto->lines->add(new Line()->setDescription('Pose')->setPrice(10000)->setQty(1));

        $component = $this->createLiveComponent(name: CreateInvoice::class, data: ['dto' => $dto])->actingAs($this->getUser());

        if (! $saved) {
            $this->expectException(UnprocessableEntityHttpException::class);
            $this->expectExceptionMessage('Tick at least one contact');
        }

        // A first round trip, as in the browser: the token comes with the page.
        $component->render();
        $component->set('invoice.subject', 'Chantier');
        $component->call($action);

        self::assertInstanceOf(RedirectResponse::class, $component->response());
    }

    /**
     * The catalogue stores prices in minor units and the money field reads
     * major units, so handing the stored integer straight to the form value
     * multiplied every catalogue line by the currency's factor — 700 EUR came
     * out as 70 000.
     */
    public function testAddFromCatalogFillsThePriceInMajorUnits(): void
    {
        $product = new Product()
            ->setName('Journée de développement')
            ->setSalePrice(BigInteger::of(70_000))
            ->setType(ProductType::Service)
            ->setUnit(QuantityUnit::Day);
        $product->setCompany($this->company);

        $entityManager = self::getContainer()->get('doctrine')->getManager();
        $entityManager->persist($product);
        $entityManager->flush();

        // Lines wait for the client: see testNoLineIsAddedBeforeTheClient().
        $dto = new InvoiceFormDTO();
        $dto->client = ClientFactory::createOne(['name' => 'Acme Corp', 'currencyCode' => 'EUR']);

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto],
        )->actingAs($this->getUser());

        $component->set('catalogProductId', (string) $product->getId());
        $component->call('addFromCatalog');

        $formValues = $component->component()->formValues;

        // Compared numerically: the field re-renders the value through its own
        // formatting, so "700.00" and "700" are both correct answers and only
        // the magnitude is being asserted here.
        self::assertSame(700.0, (float) $formValues['lines'][0]['price']);
        // Sold by the day in the catalogue, so counted in days on the line.
        self::assertSame('day', $formValues['lines'][0]['unit']);
    }

    /**
     * @throws MathException
     */
    public function testCreateInvoiceWithMultipleLines(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    /**
     * @throws MathException
     */
    public function testCreateInvoiceWithTaxRates(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();

        $tax = new Tax()
            ->setName('VAT')
            ->setRate(20)
            ->setType(Tax::TYPE_INCLUSIVE);

        $em->persist($tax);

        $em->flush();

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($component->render()->toString()));
    }

    /**
     * Tests that contacts are auto-selected when a client is pre-selected.
     * The component's PostMount hook should auto-select all contacts.
     *
     * @throws MathException
     */
    public function testCreateInvoiceWithPreselectedClientAutoSelectsContacts(): void
    {
        $client = ClientFactory::createOne([
            'name' => 'Test Client',
            'currencyCode' => 'USD',
        ]);

        ContactFactory::createOne([
            'firstName' => 'John',
            'lastName' => 'Doe',
            'email' => 'john@example.com',
            'client' => $client,
        ]);

        ContactFactory::createOne([
            'firstName' => 'Jane',
            'lastName' => 'Smith',
            'email' => 'jane@example.com',
            'client' => $client,
        ]);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->client = $client;
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        $rendered = $component->render()
            ->toString();

        // Verify both contacts are displayed
        self::assertStringContainsString('John Doe', $rendered);
        self::assertStringContainsString('Jane Smith', $rendered);

        // Verify checkboxes are checked (contacts are selected by PostMount hook)
        self::assertStringContainsString('checked', $rendered);

        $this->assertMatchesHtmlSnapshot($this->replaceChecksum($this->replaceUuid($rendered)));
    }

    /**
     * Regression test for issue #2347.
     *
     * When editing a Pending invoice (accept transition already applied) and clicking
     * "Save & Send", the component must not throw NotEnabledTransitionException.
     * The workflow guard introduced in CreateInvoice::saveInvoice() skips the
     * accept transition when it is no longer enabled.
     */
    public function testSaveSendDoesNotThrowWhenInvoiceAlreadyPending(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();

        $client = ClientFactory::createOne([
            'name' => 'Acme Corp',
            'currencyCode' => 'USD',
        ]);

        $contact = ContactFactory::createOne([
            'firstName' => 'Alice',
            'lastName' => 'Smith',
            'email' => 'alice@example.com',
            'client' => $client,
        ]);

        // Build a persisted Pending invoice (accept transition already applied).
        $line = new Line()
            ->setDescription('Consulting')
            ->setPrice(10000)
            ->setQty(1);

        $invoice = new Invoice();
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setClient($client);
        $invoice->setInvoiceId('INV-TEST-001');
        $invoice->setInvoiceDate(CarbonImmutable::parse('2024-01-15'));
        $invoice->addUser($contact);
        $invoice->addLine($line);

        $em->persist($invoice);
        $em->flush();

        // Verify the accept transition is indeed unavailable for a Pending invoice.
        /** @var WorkflowInterface $stateMachine */
        $stateMachine = self::getContainer()->get('state_machine.invoice');
        self::assertFalse(
            $stateMachine->can($invoice, Graph::TRANSITION_ACCEPT),
            'The accept transition must not be available for a Pending invoice.',
        );

        // Build the DTO from the existing invoice (simulates the edit page load).
        /** @var InvoiceFormManager $formManager */
        $formManager = self::getContainer()->get(InvoiceFormManager::class);
        $dto = $formManager->createDTOFromInvoice($invoice);

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: [
                'dto' => $dto,
                'isEdit' => true,
                'invoice' => $invoice,
            ],
            client: $this->client,
        )->actingAs($this->getUser());

        // Before the fix this threw NotEnabledTransitionException.
        $component->call('saveSend');

        // The invoice status must remain Pending — no re-accept attempted.
        $em = self::getContainer()->get('doctrine')->getManager();
        $refreshedInvoice = $em->find(Invoice::class, $invoice->getId());
        self::assertNotNull($refreshedInvoice);
        self::assertSame(InvoiceStatus::Pending, $refreshedInvoice->getStatus());

        // The action must have produced a redirect (not a 422 / exception page).
        $response = $this->client->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    /**
     * "Save and send" on the form only emailed: an invoice to a business client
     * never reached the electronic invoicing platform, as the Send action on
     * the invoice page does (test instance, 30/11/2026).
     */
    public function testSaveSendAlsoSendsTheElectronicInvoice(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();

        $client = ClientFactory::createOne(['name' => 'Tricatel', 'currencyCode' => 'EUR']);
        $contact = ContactFactory::createOne(['firstName' => 'Alice', 'lastName' => 'Smith', 'email' => 'alice@example.com', 'client' => $client]);

        $invoice = new Invoice();
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setClient($client);
        $invoice->setInvoiceId('INV-TEST-002');
        $invoice->setInvoiceDate(CarbonImmutable::parse('2024-01-15'));
        $invoice->addUser($contact);
        $invoice->addLine(new Line()->setDescription('Consulting')->setPrice(10000)->setQty(1));
        $em->persist($invoice);
        $em->flush();

        $submission = new ElectronicInvoiceSubmission();
        $submission->setSuccess(true);
        $sent = [];
        $manager = $this->createStub(ElectronicInvoiceManagerInterface::class);
        $manager->method('isEligible')->willReturn(true);
        $manager->method('send')->willReturnCallback(static function (Invoice $sentInvoice) use (&$sent, $submission): ElectronicInvoiceSubmission {
            $sent[] = (string) $sentInvoice->getId();

            return $submission;
        });

        $this->client->disableReboot();
        $this->client->getContainer()->set(ElectronicInvoiceManagerInterface::class, $manager);

        $dto = self::getContainer()->get(InvoiceFormManager::class)->createDTOFromInvoice($invoice);

        $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto, 'isEdit' => true, 'invoice' => $invoice],
            client: $this->client,
        )->actingAs($this->getUser())->call('saveSend');

        self::assertInstanceOf(RedirectResponse::class, $this->client->getResponse());
        self::assertSame([(string) $invoice->getId()], $sent, 'Sent once, through the platform.');
    }

    /**
     * "Save and send" asks first, and says what it is about to do: a new
     * invoice is validated, and leaves electronically and by email to the
     * selected contacts (30/11/2026).
     */
    public function testTheSendConfirmationSaysHowTheInvoiceLeaves(): void
    {
        $client = ClientFactory::createOne(['name' => 'Tricatel', 'currencyCode' => 'EUR']);
        ContactFactory::createOne(['firstName' => 'John', 'lastName' => 'Doe', 'email' => 'john@example.com', 'client' => $client]);

        $manager = $this->createStub(ElectronicInvoiceManagerInterface::class);
        $manager->method('isEligible')->willReturn(true);
        self::getContainer()->set(ElectronicInvoiceManagerInterface::class, $manager);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->client = $client;
        $dto->lines->add(new Line()->setPrice(10000)->setQty(1));

        $rendered = $this->createLiveComponent(name: CreateInvoice::class, data: ['dto' => $dto])
            ->actingAs($this->getUser())
            ->render()
            ->toString();

        self::assertStringContainsString('data-bs-target="#invoice-send-confirm-modal"', $rendered);
        self::assertStringContainsString('Issue and send the invoice?', $rendered);
        self::assertStringContainsString('The invoice will be issued', $rendered);
        self::assertStringContainsString('through electronic invoicing', $rendered);
        self::assertStringContainsString('john@example.com', $rendered);
    }

    /**
     * Nobody ticked: "Save and send" goes to the client's contacts, and the
     * confirmation names them (test instance, 07/12/2026).
     */
    public function testSaveSendGoesToTheClientsContactsWhenNobodyIsTicked(): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();

        $client = ClientFactory::createOne(['name' => 'Acme Corp', 'currencyCode' => 'USD', 'contacts' => []]);
        $client->addContact(ContactFactory::createOne(['email' => 'compta@example.org', 'client' => $client]));

        $invoice = new Invoice();
        $invoice->setStatus(InvoiceStatus::Pending);
        $invoice->setClient($client);
        $invoice->setInvoiceId('INV-TEST-002');
        $invoice->setInvoiceDate(CarbonImmutable::parse('2024-01-15'));
        $invoice->addLine(new Line()->setDescription('Consulting')->setPrice(10000)->setQty(1));

        $em->persist($invoice);
        $em->flush();

        $formManager = self::getContainer()->get(InvoiceFormManager::class);
        self::assertInstanceOf(InvoiceFormManager::class, $formManager);

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $formManager->createDTOFromInvoice($invoice), 'isEdit' => true, 'invoice' => $invoice],
            client: $this->client,
        )->actingAs($this->getUser());

        self::assertStringContainsString('compta@example.org', $component->render()->crawler()->filter('#invoice-send-confirm-modal')->text());

        $component->call('saveSend');

        self::assertInstanceOf(RedirectResponse::class, $this->client->getResponse());

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();
        $saved = $em->find(Invoice::class, $invoice->getId());
        self::assertInstanceOf(Invoice::class, $saved);
        self::assertCount(1, $saved->getUsers());
        self::assertSame('compta@example.org', $saved->getUsers()->first()->getEmail());
    }

    /**
     * No client, no lines: they are priced in the client's currency and taxes,
     * and the totals wait for it (test instance, 05/10/2026).
     */
    public function testNoLineIsAddedBeforeTheClient(): void
    {
        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto],
            client: $this->client,
        )->actingAs($this->getUser());

        $html = $component->render()->toString();
        self::assertStringContainsString('Choose the client first', $html);

        $component->call('addNote');
        self::assertSame([], $component->component()->formValues['lines'] ?? []);

        // The client chosen, the first line opens on its own.
        $client = ClientFactory::createOne(['name' => 'Acme Corp', 'currencyCode' => 'EUR']);
        $html = $component->set('invoice.client', (string) $client->getId())->render()->toString();

        self::assertCount(1, $component->component()->formValues['lines']);
        self::assertStringNotContainsString('Choose the client first', $html);
        self::assertStringContainsString('invoice[lines][0][description]', $html);
    }

    public function testANoteIsAddedAndMovedToTheTop(): void
    {
        $component = $this->editorWithLines([
            ['description' => 'Design work', 'price' => '100', 'qty' => '1'],
            ['description' => 'Build work', 'price' => '200', 'qty' => '1'],
        ], 'INV-NOTE-UI');

        $component->call('addNote');
        $component->call('moveLine', ['line' => '2', 'direction' => 'up']);
        $component->call('moveLine', ['line' => '2', 'direction' => 'up']);

        $instance = $component->component();
        self::assertInstanceOf(CreateInvoice::class, $instance);
        self::assertSame('1', $instance->formValues['lines'][2]['note']);
        self::assertSame(['0', '1', '2'], [$instance->formValues['lines'][2]['position'], $instance->formValues['lines'][0]['position'], $instance->formValues['lines'][1]['position']]);

        $html = $component->render()->toString();
        self::assertNotFalse(strpos($html, 'billing-item-note'));
        self::assertLessThan(strpos($html, '<div class="billing-item-row">'), strpos($html, 'billing-item-note'), 'The note comes first.');
    }

    /**
     * Sent with a price, a quantity and a tax, a note is still only text; the
     * lines come back in the order of their positions, not of their writing.
     */
    public function testANoteIsSavedAsTextOnly(): void
    {
        $client = ClientFactory::createOne(['name' => 'Acme Corp', 'currencyCode' => 'USD']);

        $work = new Line()->setDescription('Design work')->setPrice(10000)->setQty(2)->setPosition(1);
        $note = new Line()->setDescription('Phase 1')->setNote(true)->setPrice(99900)->setQty(3)->setPosition(0);
        $lineTax = new \Augias\TaxBundle\Entity\LineTax();
        $lineTax->setNameSnapshot('VAT');
        $lineTax->setRateSnapshot('20.0000');
        $note->addTax($lineTax);

        $invoice = new Invoice();
        $invoice->setStatus(InvoiceStatus::Draft);
        $invoice->setClient($client);
        $invoice->setInvoiceId('INV-NOTE-SAVE');
        $invoice->setInvoiceDate(CarbonImmutable::parse('2024-01-15'));
        $invoice->addLine($work);
        $invoice->addLine($note);

        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist($invoice);
        $em->flush();
        $em->clear();

        $invoice = $em->getRepository(Invoice::class)->findOneBy(['invoiceId' => 'INV-NOTE-SAVE']);
        self::assertInstanceOf(Invoice::class, $invoice);

        $lines = array_values($invoice->getLines()->toArray());
        self::assertCount(2, $lines);
        self::assertTrue($lines[0]->isNote(), 'Position 0 first, though written second.');
        self::assertTrue($lines[0]->getTotal()->isZero());
        self::assertCount(0, $lines[0]->getTaxes());
        self::assertFalse($lines[1]->isNote());
        self::assertTrue($invoice->getBaseTotal()->isEqualTo(20000));
        self::assertTrue($invoice->getTax()->isZero(), 'The note\'s tax went with it.');
    }

    /**
     * @param list<array<string, string>> $lines
     */
    private function editorWithLines(array $lines, string $invoiceId): \Symfony\UX\LiveComponent\Test\TestLiveComponent
    {
        $client = ClientFactory::createOne(['name' => 'Acme Corp', 'currencyCode' => 'USD']);
        $contact = ContactFactory::createOne(['firstName' => 'Alice', 'lastName' => 'Smith', 'email' => 'alice@example.com', 'client' => $client]);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto],
            client: $this->client,
        )->actingAs($this->getUser());

        $component->render();
        $component->submitForm([
            'invoice' => [
                'clientMode' => 'existing',
                'client' => (string) $client->getId(),
                'users' => [(string) $contact->getId()],
                'invoiceId' => $invoiceId,
                'invoiceDate' => '2021-01-01',
                'lines' => $lines,
                'total' => '0',
                'baseTotal' => '0',
                'tax' => '0',
                'terms' => '',
                'notes' => '',
            ],
        ]);

        return $component;
    }

    /**
     * Tests that the component correctly tracks previous client ID.
     * The PostMount hook should set previousClientId when auto-selecting contacts.
     */
    public function testPreviousClientIdIsTracked(): void
    {
        $client = ClientFactory::createOne([
            'name' => 'Test Client',
            'currencyCode' => 'USD',
        ]);

        ContactFactory::createOne([
            'firstName' => 'John',
            'lastName' => 'Doe',
            'email' => 'john@example.com',
            'client' => $client,
        ]);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');
        $dto->client = $client;

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto]
        )->actingAs($this->getUser());

        // Render the component
        $component->render();

        // Access the component instance to verify previousClientId is set
        $componentInstance = $component->component();

        self::assertInstanceOf(CreateInvoice::class, $componentInstance);
        self::assertSame((string) $client->getId(), $componentInstance->previousClientId);
    }

    /**
     * The whole chain a percentage discount travels: the select's value reaches
     * the DTO's Discount, is stored as the percentage itself, and is applied to
     * the tax-inclusive total.
     *
     * 100.00 x 2 = 200.00, so 15% off is 30.00 and the total 170.00. Two steps
     * of that used to return zero on their own: a null discount on the DTO
     * published an empty type in the live props, and Discount::setValue()
     * dropped the amount for any type it did not recognise.
     *
     * Asserted on the rendered totals rather than on the component's own DTO:
     * component() hands back an instance hydrated from the response props, and
     * the DTO is not a LiveProp, so its discount there is a fresh one that was
     * never bound to the submitted form.
     */
    public function testAPercentageDiscountSubmittedThroughTheFormIsApplied(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD']);

        $contact = ContactFactory::createOne([
            'firstName' => 'John',
            'lastName' => 'Doe',
            'email' => 'john@example.com',
            'client' => $client,
        ]);

        $dto = new InvoiceFormDTO();
        $dto->invoiceDate = CarbonImmutable::parse('2021-01-01');

        $component = $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $dto],
            client: $this->client,
        )->actingAs($this->getUser());

        $component->render();

        $component->submitForm([
            'invoice' => [
                'clientMode' => 'existing',
                'client' => (string) $client->getId(),
                'users' => [(string) $contact->getId()],
                'invoiceId' => 'INV-DISCOUNT-001',
                'invoiceDate' => '2021-01-01',
                'lines' => [['description' => 'Consulting', 'price' => '100', 'qty' => '2']],
                'discount' => ['type' => 'percentage', 'value' => '15'],
                'total' => '0',
                'baseTotal' => '0',
                'tax' => '0',
                'terms' => '',
                'notes' => '',
            ],
        ]);

        $componentInstance = $component->component();
        self::assertInstanceOf(CreateInvoice::class, $componentInstance);

        // Stored and read back as typed, with no scaling in between.
        self::assertSame(
            ['type' => Discount::TYPE_PERCENTAGE, 'value' => '15'],
            $componentInstance->formValues['discount'],
        );

        preg_match_all('#totals-value">([^<]*)<#', $component->render()->toString(), $totals);

        self::assertSame(['$200.00', '$30.00', '$170.00'], $totals[1]);
    }
}
