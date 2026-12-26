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

namespace Augias\McpBundle\Tests\Assistant;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\CatalogBundle\Entity\Product;
use Augias\ClientBundle\Registry\CompanyRegistry;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\ClientBundle\Tests\Registry\CompanyRegistryTest;
use Augias\CoreBundle\Contracts\EmailVerificationGateInterface;
use Augias\InstallBundle\Test\EnsureApplicationInstalled;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Repository\InvoiceRepository;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\McpBundle\Assistant\ActionPreview;
use Augias\McpBundle\Assistant\Assistant;
use Augias\McpBundle\Assistant\AssistantClient;
use Augias\McpBundle\Assistant\AssistantToolbox;
use Augias\McpBundle\Mcp\Tool\PlanLimits;
use Augias\McpBundle\Tests\Functional\SignsInMember;
use Augias\QuoteBundle\Config\ConfigProvider;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use Augias\SettingsBundle\SystemConfig;
use Augias\UserBundle\Enum\CompanyRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use function array_column;
use function array_fill;
use function array_filter;
use function array_key_last;
use function array_values;
use function json_decode;
use function json_encode;
use function strpos;
use function substr;

/**
 * The built-in assistant answers from the MCP tools that read, and proposes
 * the chosen few that write, which run only once confirmed (Rémi,
 * 23/11/2026 and 24/11/2026).
 */
#[CoversClass(Assistant::class)]
#[CoversClass(AssistantToolbox::class)]
#[Group('functional')]
final class AssistantTest extends KernelTestCase
{
    use EnsureApplicationInstalled;
    use SignsInMember;

    /**
     * @var list<array<string, mixed>> what the model was sent, request by request
     */
    private array $sent = [];

    public function testReadToolsAndTheChosenWriteToolsAreOffered(): void
    {
        $definitions = $this->toolbox()->definitions();
        $names = array_column(array_column($definitions, 'function'), 'name');

        self::assertContains('list_invoices_by_status', $names);
        self::assertContains('create_quote', $names);
        self::assertContains('create_product', $names);
        self::assertContains('record_payment', $names);
        self::assertContains('create_bill', $names);
        self::assertContains('search_documentation', $names);
        self::assertContains('create_credit_note', $names);
        self::assertContains('delete_document', $names);
        // Out of reach: using a credit note, answers to suppliers, the books.
        self::assertNotContains('delete_product', $names);
        self::assertNotContains('allocate_credit_note', $names);
        self::assertNotContains('use_supplier_credit_note', $names);
        self::assertNotContains('respond_to_received_invoice', $names);
        self::assertNotContains('add_ledger_entry', $names);

        $quote = array_values(array_filter($definitions, static fn (array $d): bool => $d['function']['name'] === 'create_quote'))[0];
        self::assertStringContainsString('the person confirms it', $quote['function']['description']);
    }

    public function testAWriteToolIsNotRunAsTheModelAsks(): void
    {
        self::assertStringContainsString('only run once the person has confirmed it', $this->toolbox()->call('create_invoice', ['client_id' => 'x']));
        self::assertStringStartsWith('Error: no read-only tool', $this->toolbox()->call('delete_product', ['id' => 'x']));
        self::assertStringStartsWith('Error:', $this->toolbox()->run('delete_product', ['id' => 'x']));
    }

    public function testOnlyClientsAndContactsAreCreatedAsResources(): void
    {
        self::assertNull($this->toolbox()->refusal('create_resource', ['resource' => 'client', 'data' => ['name' => 'Google France', 'currency_code' => 'EUR', 'is_company' => true, 'siret' => '44306184100047']]));
        self::assertNotNull($this->toolbox()->refusal('create_resource', ['resource' => 'tax', 'data' => []]));
    }

    /**
     * Rémi's question of 17/12/2026: what it does for clients and
     * suppliers. Deleted too, as long as nothing was made with them.
     */
    public function testAClientAndASupplierAreCreatedChangedAndDeleted(): void
    {
        $toolbox = $this->toolbox();
        $repository = self::getContainer()->get('doctrine')->getManager()->getRepository(\Augias\ClientBundle\Entity\Client::class);

        foreach (['Google France' => ['44306184100047', false], 'Papeterie Martin' => ['21380037800019', true]] as $name => [$siret, $supplier]) {
            $data = ['name' => $name, 'currency_code' => 'EUR', 'siret' => $siret, 'is_supplier' => $supplier, 'is_client' => ! $supplier];
            $arguments = $toolbox->prepared('create_resource', ['resource' => 'client', 'data' => $data]);
            self::assertNull($toolbox->refusal('create_resource', $arguments));
            self::assertStringNotContainsString('Error:', $toolbox->run('create_resource', $arguments));

            $client = $repository->findOneBy(['name' => $name]);
            self::assertInstanceOf(\Augias\ClientBundle\Entity\Client::class, $client);
            self::assertSame($supplier, $client->isSupplier());
            $id = (string) $client->getId()?->toRfc4122();

            self::assertStringNotContainsString('Error:', $toolbox->run('update_resource', ['resource' => 'client', 'id' => $id, 'data' => ['name' => $name . ' SAS']]));
            self::assertSame($name . ' SAS', $client->getName());

            self::assertStringNotContainsString('Error:', $toolbox->run('delete_resource', ['resource' => 'client', 'id' => $id]));
            self::assertNull($repository->findOneBy(['name' => $name . ' SAS']));
        }
    }

    /**
     * A draft is enough to keep the client: the MCP tool would take it away
     * with them. An archived document too, though the lists hide it.
     */
    public function testAClientWithAnyDocumentIsNotDeleted(): void
    {
        $toolbox = $this->toolbox();

        foreach (['draft' => null, 'archived' => true] as $case => $archived) {
            $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Client ' . $case]);
            QuoteFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => QuoteStatus::Draft, 'archived' => $archived]);
            $arguments = ['resource' => 'client', 'id' => $client->getId()->toRfc4122()];

            self::assertStringContainsString('has documents', (string) $toolbox->refusal('delete_resource', $arguments), $case);
            self::assertStringStartsWith('Error:', $toolbox->run('delete_resource', $arguments));
        }

        $supplier = ClientFactory::createOne(['company' => $this->company, 'name' => 'Fournisseur', 'isSupplier' => true, 'currencyCode' => 'EUR']);
        $id = $supplier->getId()->toRfc4122();
        self::assertStringNotContainsString('Error:', $toolbox->run('create_bill', ['supplier_id' => $id, 'total_amount' => 1000]));
        self::assertStringContainsString('has documents', (string) $toolbox->refusal('delete_resource', ['resource' => 'client', 'id' => $id]));

        // Nothing else goes this way.
        self::assertNotNull($toolbox->refusal('delete_resource', ['resource' => 'contact', 'id' => $id]));
        self::assertNotNull($toolbox->refusal('delete_resource', ['resource' => 'tax', 'id' => $id]));
    }

    public function testOnlyADraftIsDeleted(): void
    {
        $toolbox = $this->toolbox();
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        $draft = InvoiceFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => InvoiceStatus::Draft])->getId()->toRfc4122();
        $issued = InvoiceFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => InvoiceStatus::Pending])->getId()->toRfc4122();

        self::assertStringContainsString('has been issued', (string) $toolbox->refusal('delete_document', ['kind' => 'invoice', 'id' => $issued]));
        self::assertNotNull($toolbox->refusal('delete_document', ['kind' => 'recurring_invoice', 'id' => $issued]));
        self::assertNull($toolbox->refusal('delete_document', ['kind' => 'invoice', 'id' => $draft]));

        // The card tells which one: its client and its total, not its id.
        $preview = self::getContainer()->get(ActionPreview::class)->describe('delete_document', ['kind' => 'invoice', 'id' => $draft]);
        self::assertSame('Delete this draft for good', $preview['title']);
        self::assertStringContainsString((string) $client->getName(), $preview['details'][0]['value']);
        self::assertStringContainsString('€', $preview['details'][1]['value']);

        self::assertStringNotContainsString('Error:', $toolbox->run('delete_document', ['kind' => 'invoice', 'id' => $draft]));
    }

    /**
     * « Une confirmation par demande, si double, triple » (Rémi, 26/12/2026):
     * the deletions asked for together are on one card, each written on it.
     */
    public function testDeletionsAskedForTogetherAreOnOneCard(): void
    {
        $this->asTheAssistant();
        $ids = [];

        foreach (['A', 'B'] as $name) {
            $ids[] = ClientFactory::createOne(['company' => $this->company, 'name' => $name])->getId()->toRfc4122();
        }

        $delete = static fn (int $i): array => ['tool_calls' => [['id' => 'call_' . $i, 'type' => 'function', 'function' => ['name' => 'delete_resource', 'arguments' => (string) json_encode(['resource' => 'client', 'id' => $ids[$i]])]]]];
        $proposal = $this->assistant([$delete(0), $delete(1), ['content' => 'Deux fiches à supprimer.']])->ask('Supprime les clients A et B', 'Augias')->proposal;

        self::assertNotNull($proposal);
        self::assertContains('delete_resource', array_column(array_column($this->sent[0]['tools'], 'function'), 'name'));
        self::assertSame($ids, array_column(array_column($proposal->steps, 'arguments'), 'id'));

        $card = self::getContainer()->get(ActionPreview::class)->describeAll($proposal->steps);
        self::assertStringContainsString('A', $card['details'][0]['value']);
        self::assertStringContainsString('B', $card['details'][1]['value']);

        $repository = self::getContainer()->get('doctrine')->getManager()->getRepository(\Augias\ClientBundle\Entity\Client::class);
        self::assertSame(2, $repository->count(['name' => ['A', 'B']]));
        $this->toolbox()->runAll($proposal->steps);
        self::assertSame(0, $repository->count(['name' => ['A', 'B']]));
    }

    public function testACreditNoteIsDraftedThenIssuedOnItsOwnConfirmation(): void
    {
        $toolbox = $this->toolbox();
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'name' => 'Dupont SARL']);
        self::assertStringNotContainsString('Error:', $toolbox->run('create_invoice', ['client_id' => $client->getId()->toRfc4122(), 'lines' => [['description' => 'Mission', 'price' => 12000, 'qty' => 1]]]));
        $invoice = self::getContainer()->get('doctrine')->getManager()->getRepository(Invoice::class)->findOneBy(['client' => $client->getId()]);
        self::assertInstanceOf(Invoice::class, $invoice);
        self::getContainer()->get('state_machine.invoice')->apply($invoice, 'accept');
        $invoiceId = (string) $invoice->getId()?->toRfc4122();
        $arguments = ['reason' => 'rebate', 'invoice_id' => $invoiceId, 'lines' => [['description' => 'Remise', 'price' => 2000, 'qty' => 1]], 'contact_ids' => [ContactFactory::createOne(['company' => $this->company, 'client' => $client])->getId()->toRfc4122()]];
        $manager = self::getContainer()->get('doctrine')->getManager();
        $notes = $manager->getRepository(CreditNote::class);

        // More than the invoice charged: the person is not even asked.
        self::assertStringContainsString('more than what is left to credit', (string) $toolbox->refusal('create_credit_note', ['lines' => [['description' => 'Remise', 'price' => 20000, 'qty' => 1]]] + $arguments));
        self::assertStringContainsString('Invalid reason', (string) $toolbox->refusal('create_credit_note', ['reason' => 'x'] + $arguments));
        self::assertNull($toolbox->refusal('create_credit_note', $arguments));
        // Checked, not made.
        $manager->flush();
        self::assertSame(0, $notes->count([]));

        self::assertStringNotContainsString('Error:', $toolbox->run('create_credit_note', $arguments));
        $note = $notes->findOneBy([]);
        self::assertInstanceOf(CreditNote::class, $note);
        self::assertFalse($note->isIssued());
        $id = ['credit_note_id' => (string) $note->getId()?->toRfc4122()];

        self::assertNull($toolbox->refusal('update_credit_note', $id + ['changes' => ['subject' => 'Ristourne']]));
        self::assertStringNotContainsString('Error:', $toolbox->run('update_credit_note', $id + ['changes' => ['subject' => 'Ristourne']]));

        // Changed past what was invoiced: caught when it is issued.
        self::assertStringNotContainsString('Error:', $toolbox->run('update_credit_note', $id + ['changes' => ['lines' => [['description' => 'Remise', 'price' => 20000, 'qty' => 1]]]]));
        self::assertStringContainsString('more than what is left to credit', (string) $toolbox->refusal('issue_credit_note', $id));
        self::assertStringNotContainsString('Error:', $toolbox->run('update_credit_note', $id + ['changes' => ['lines' => [['description' => 'Remise', 'price' => 2000, 'qty' => 1]]]]));

        $draft = [['tool' => 'create_credit_note', 'arguments' => []]];
        self::assertFalse($toolbox->sharesCard('issue_credit_note', $draft));
        self::assertFalse($toolbox->sharesCard('send_credit_note', $draft));
        self::assertTrue($toolbox->sharesCard('create_invoice', $draft));
        $preview = self::getContainer()->get(ActionPreview::class)->describe('issue_credit_note', $id);
        self::assertSame('Draft credit note — Dupont SARL', $preview['details'][0]['value']);
        self::assertStringContainsString('20.00', $preview['details'][1]['value']);

        self::assertStringNotContainsString('Error:', $toolbox->run('issue_credit_note', $id));
        self::assertTrue($note->isIssued());
        self::assertNotNull($toolbox->refusal('update_credit_note', $id + ['changes' => ['subject' => 'x']]));
        self::assertNotNull($toolbox->refusal('issue_credit_note', $id));
        self::assertStringContainsString('has been issued', (string) $toolbox->refusal('delete_document', ['kind' => 'credit_note', 'id' => $id['credit_note_id']]));
    }

    public function testASupplierCreditNoteIsEnteredAndChangedInDraft(): void
    {
        $toolbox = $this->toolbox();
        $arguments = ['supplier_name' => 'Papeterie Martin', 'total_amount' => 3000, 'kind' => 'credit_note', 'bill_number' => 'AV-9'];
        self::assertNull($toolbox->refusal('create_bill', $arguments));
        self::assertStringNotContainsString('Error:', $toolbox->run('create_bill', $arguments));

        $bills = self::getContainer()->get('doctrine')->getManager()->getRepository(Bill::class);
        $note = $bills->findOneBy(['billNumber' => 'AV-9']);
        self::assertInstanceOf(Bill::class, $note);
        self::assertTrue($note->isCreditNote());
        $id = (string) $note->getId()?->toRfc4122();

        self::assertNull($toolbox->refusal('update_bill', ['bill_id' => $id, 'changes' => ['total_amount' => 3500]]));
        self::assertStringNotContainsString('Error:', $toolbox->run('update_bill', ['bill_id' => $id, 'changes' => ['total_amount' => 3500]]));

        // An ordinary purchase is changed on its page.
        $toolbox->run('create_bill', ['supplier_name' => 'Papeterie Martin', 'total_amount' => 5000, 'bill_number' => 'F-1']);
        $purchase = $bills->findOneBy(['billNumber' => 'F-1']);
        self::assertInstanceOf(Bill::class, $purchase);
        self::assertNotNull($toolbox->refusal('update_bill', ['bill_id' => (string) $purchase->getId()?->toRfc4122(), 'changes' => ['total_amount' => 1]]));

        self::assertStringNotContainsString('Error:', $toolbox->run('delete_document', ['kind' => 'bill', 'id' => $id]));
        self::assertNull($bills->findOneBy(['billNumber' => 'AV-9']));
    }

    /**
     * « Avoir » is also a verb: it alone brings no tool to credit with.
     */
    public function testTheWordsThatBringCreditNotesAndDeletion(): void
    {
        self::assertContains('credit_notes', AssistantToolbox::familiesFor('Fais un avoir de 50 € sur la facture FACT-12'));
        self::assertNotContains('credit_notes', AssistantToolbox::familiesFor('Je voudrais avoir la liste des devis'));
        self::assertContains('deletion', AssistantToolbox::familiesFor('Supprime le devis brouillon de Dupont'));
        self::assertNotContains('deletion', AssistantToolbox::familiesFor('Combien me reste-t-il si tu retires les achats ?'));
    }

    /**
     * « Comment faire… ? » is answered from the documentation, with the
     * page's address, as the pages say it: no note about amounts on top.
     */
    public function testTheModelReadsTheDocumentation(): void
    {
        $answer = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'search_documentation', 'arguments' => '{"query":"annuler facture avoir"}']]]],
            ['content' => 'Depuis la facture, établissez un avoir. [Avoirs](https://augias.herc-si.fr/docs/invoices/credit-notes/)'],
        ])->ask('Comment j\'annule une facture ?', 'Augias');

        self::assertContains('search_documentation', array_column(array_column($this->sent[0]['tools'], 'function'), 'name'));
        self::assertSame(['search_documentation'], $answer->toolsUsed);
        $read = (string) $this->sent[1]['messages'][array_key_last($this->sent[1]['messages'])]['content'];
        self::assertStringContainsString('URL: https://augias.herc-si.fr/docs/invoices/credit-notes/', $read);
        self::assertStringNotContainsString(AssistantToolbox::AMOUNTS_NOTE, $read);
        self::assertStringNotContainsString('cut short', $read);
        // Self-hosted: no plan to speak of.
        self::assertStringNotContainsString('Voir les offres', $this->sent[0]['messages'][0]['content']);
    }

    /**
     * Asked for what the plan leaves out, it says so and gives the plans
     * (Rémi, 17/12/2026), rather than explaining a closed screen.
     */
    public function testTheModelKnowsWhatThePlanLeavesOut(): void
    {
        $gate = $this->createStub(FeatureGate::class);
        $gate->method('isEnabled')->willReturnCallback(static fn (string $key): bool => $key !== 'automated_reminders');
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('https://augias.example/subscription/plans');
        self::getContainer()->set(PlanLimits::class, new PlanLimits($gate, $this->createStub(InvoiceRepository::class), new MockClock(), $this->createStub(EmailVerificationGateInterface::class), $urls));

        $this->assistant([['content' => 'Votre offre ne comprend pas les relances automatiques.']])->ask('Active les relances automatiques', 'Augias');

        $prompt = $this->sent[0]['messages'][0]['content'];
        self::assertStringContainsString('ne comprend pas : Relances automatiques. ', $prompt);
        self::assertStringContainsString('[Voir les offres](https://augias.example/subscription/plans)', $prompt);
    }

    public function testAChangeTheModelAsksForIsProposedThenMadeOnceConfirmed(): void
    {
        $assistant = $this->assistant([
            ['content' => 'Je propose de l\'ajouter.', 'tool_calls' => [
                ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'create_product', 'arguments' => '{"name":"Conseil","sale_price":8000,"unit":"hour"}']],
                ['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'create_product', 'arguments' => '{"name":"Audit","sale_price":50000}']],
            ]],
            ['content' => 'Voilà les deux.'],
            ['content' => '« Conseil » est au catalogue, à 80,00 € de l\'heure.'],
        ]);

        $answer = $assistant->ask('Ajoute Conseil à 80 € de l\'heure', 'Augias');

        // Nothing written yet: a proposal of both, once the model has nothing to add.
        self::assertNotNull($answer->proposal);
        self::assertSame('create_product', $answer->proposal->steps[0]['tool']);
        self::assertSame(8000, $answer->proposal->steps[0]['arguments']['sale_price']);
        self::assertCount(2, $this->sent);
        self::assertSame(0, $this->products('Conseil'));

        $outcomes = array_column($this->toolbox()->runAll($answer->proposal->steps), 'outcome');
        self::assertSame(1, $this->products('Conseil'));
        self::assertSame(1, $this->products('Audit'));

        $after = $assistant->resume($answer->proposal, $outcomes, 'Augias');
        self::assertSame('« Conseil » est au catalogue, à 80,00 € de l\'heure.', $after->text);

        // The model got both results, in the order it asked.
        $messages = $this->sent[array_key_last($this->sent)]['messages'];
        $tools = array_values(array_filter($messages, static fn (array $m): bool => $m['role'] === 'tool'));
        self::assertSame(['call_1', 'call_2'], array_column($tools, 'tool_call_id'));
        self::assertSame($outcomes, array_column($tools, 'content'));
    }

    /**
     * Rémi confirmed a client three times on app-test (26/11/2026): the
     * first two were refused once confirmed. A creation that would be
     * refused goes back to the model, not to the person.
     */
    public function testACreationThatWouldBeRefusedIsNotShownToConfirm(): void
    {
        $invalid = '{"resource":"client","data":{"name":"Burger Queen","currency_code":"EUR","is_company":true}}';
        $valid = '{"resource":"client","data":{"name":"Burger Queen","currency_code":"EUR","is_company":true,"siret":"44306184100047"}}';

        $answer = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'create_resource', 'arguments' => $invalid]]]],
            ['tool_calls' => [['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'create_resource', 'arguments' => $valid]]]],
        ])->ask('Crée le client Burger Queen', 'Augias');

        // The model learnt why, and only its second try reached the person.
        $refused = $this->sent[1]['messages'][array_key_last($this->sent[1]['messages'])];
        self::assertSame('call_1', $refused['tool_call_id']);
        self::assertStringStartsWith('Error: Validation failed', $refused['content']);
        self::assertNotNull($answer->proposal);
        self::assertCount(1, $answer->proposal->steps);
        self::assertSame(0, self::getContainer()->get('doctrine')->getManager()->getRepository(\Augias\ClientBundle\Entity\Client::class)->count(['name' => 'Burger Queen']));
    }

    /**
     * The same, for a quote: three times confirmed and refused on app-test
     * (26/11/2026), the model changing the client between tries.
     */
    public function testAQuoteThatWouldBeRefusedIsNotShownToConfirm(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Philippe Tract', 'isCompany' => false]);
        $clientId = $client->getId()->toRfc4122();
        $toolbox = $this->toolbox();

        self::assertStringContainsString('requires a "price"', (string) $toolbox->refusal('create_quote', ['client_id' => $clientId, 'lines' => [['description' => 'Audit', 'qty' => 1]]]));
        self::assertStringContainsString('requires a "price"', (string) $toolbox->refusal('create_invoice', ['client_id' => $clientId, 'lines' => '[{"description": "Audit", "qty": 1}]']));
        self::assertStringContainsString('not found', (string) $toolbox->refusal('create_quote', ['client_id' => '01a21859-6b1c-460b-4949-c0019c343150', 'lines' => [['description' => 'Audit', 'price' => 8000, 'qty' => 1]]]));

        self::assertNull($toolbox->refusal('create_quote', ['client_id' => $clientId, 'lines' => [['description' => 'Audit', 'price' => 8000, 'qty' => 1]]]));
        self::assertNull($toolbox->refusal('create_invoice', ['client_id' => $clientId, 'lines' => [['description' => 'Audit', 'price' => 8000, 'qty' => 1]]]));

        // Checked, not made.
        $manager = self::getContainer()->get('doctrine')->getManager();
        $manager->flush();
        self::assertSame(0, $manager->getRepository(\Augias\QuoteBundle\Entity\Quote::class)->count([]));
        self::assertSame(0, $manager->getRepository(\Augias\InvoiceBundle\Entity\Invoice::class)->count([]));
    }

    /**
     * A client the model names and nothing more is a private individual: as
     * a business it needed a SIRET, and the model asked three questions
     * before proposing it (Rémi, 26/11/2026).
     */
    public function testAClientGivenOnlyItsNameIsProposedAsAPrivateIndividual(): void
    {
        $this->assistant([['content' => 'Je propose de créer Philippe Tract.']])->ask('Fais un devis pour Philippe Tract', 'Augias');
        self::assertStringContainsString('son nom suffit', $this->sent[0]['messages'][0]['content']);

        $prepared = $this->toolbox()->prepared('create_resource', ['resource' => 'client', 'data' => '{"name":"Philippe Tract","currency_code":"EUR"}']);
        self::assertSame(['is_company' => false, 'name' => 'Philippe Tract', 'currency_code' => 'EUR'], $prepared['data']);

        // Given a SIRET, it is a business.
        self::assertTrue($this->toolbox()->prepared('create_resource', ['resource' => 'client', 'data' => ['name' => 'Google France', 'siret' => '44306184100047']])['data']['is_company']);
    }

    public function testANullGivenForAFieldThatTakesNoneIsLeftOut(): void
    {
        $this->toolbox();
        // In the VAT exemption, as HERC SI: a private client needs no books.
        self::getContainer()->get(\Augias\SettingsBundle\SystemConfig::class)->set(\Augias\AccountingBundle\AccountingSettings::VAT_EXEMPT, '1');
        self::assertNull($this->toolbox()->refusal('create_resource', ['resource' => 'client', 'data' => ['name' => 'Paul Martin', 'currency_code' => 'EUR', 'website' => null]]));
    }

    public function testACheckedContactIsNotSavedWithItsClient(): void
    {
        $toolbox = $this->toolbox();
        $client = $toolbox->run('create_resource', ['resource' => 'client', 'data' => ['name' => 'Google France', 'currency_code' => 'EUR', 'is_company' => true, 'siret' => '44306184100047']]);
        $client = json_decode(substr($client, \strlen(AssistantToolbox::AMOUNTS_NOTE) + 1), true);
        self::assertIsArray($client, 'The client could not be created.');

        self::assertNull($toolbox->refusal('create_resource', ['resource' => 'contact', 'data' => ['client_id' => $client['id'], 'first_name' => 'Jean', 'email' => 'jean@example.com']]));

        $manager = self::getContainer()->get('doctrine')->getManager();
        $manager->flush();
        self::assertSame(0, $manager->getRepository(\Augias\ClientBundle\Entity\Contact::class)->count(['email' => 'jean@example.com']));
    }

    /**
     * A company found in the register is created with its address in the
     * same change: one confirmation, not two (Rémi, 27/11/2026).
     */
    public function testAClientIsCreatedWithItsAddress(): void
    {
        $outcome = $this->toolbox()->run('create_resource', ['resource' => 'client', 'data' => [
            'name' => 'Commune de Bellegarde-Poussieu', 'currency_code' => 'EUR', 'is_company' => true, 'siret' => '21380037800019',
            'address' => ['street1' => '2 place de la Mairie', 'zip' => '38270', 'city' => 'Bellegarde-Poussieu'],
        ]]);
        self::assertStringNotContainsString('Error', $outcome);

        $client = self::getContainer()->get('doctrine')->getManager()->getRepository(\Augias\ClientBundle\Entity\Client::class)->findOneBy(['name' => 'Commune de Bellegarde-Poussieu']);
        self::assertInstanceOf(\Augias\ClientBundle\Entity\Client::class, $client);
        $address = $client->getAddresses()->first();
        self::assertInstanceOf(\Augias\ClientBundle\Entity\Address::class, $address);
        self::assertSame('38270', $address->getZip());
        self::assertSame('FR', $address->getCountry(), 'France unless said otherwise.');
    }

    /**
     * Thirty confirmations to make a quote (Rémi, 26/11/2026): once the
     * person confirms, the rest of the request is made without asking
     * again — sending apart, confirmed on its own.
     */
    /**
     * « Non » to « voulez-vous que je l'envoie ? » had the client and the
     * quote just made proposed again, and made twice (Rémi, 26/12/2026).
     */
    public function testAClientOfTheSameNameIsNotCreatedAgainUnlessThePersonSaysSo(): void
    {
        $existing = ClientFactory::createOne(['company' => $this->company, 'name' => 'Fabien', 'isCompany' => false]);
        $toolbox = $this->toolbox();
        $arguments = $toolbox->prepared('create_resource', ['resource' => 'client', 'data' => ['name' => 'fabien ', 'currency_code' => 'EUR', 'siret' => '44306184100047']]);

        self::assertStringContainsString($existing->getId()->toRfc4122(), (string) $toolbox->refusal('create_resource', $arguments));
        self::assertStringStartsWith('Error:', $toolbox->run('create_resource', $arguments));

        // Another person of that name: allowed, and said on the card.
        $arguments['data']['homonym'] = true;
        self::assertNull($toolbox->refusal('create_resource', $arguments));
        self::assertStringNotContainsString('Error:', $toolbox->run('create_resource', $arguments));

        $arguments['data']['name'] = 'Fabienne';
        unset($arguments['data']['homonym']);
        $arguments['data']['siret'] = '21380037800019';
        self::assertNull($toolbox->refusal('create_resource', $arguments));
    }

    /**
     * « La confirmation n'affiche que la fiche Fabien et pas le devis », and
     * « facture, produit, catalogue, etc., une confirmation par demande »
     * (Rémi, 26/12/2026): everything on one card, then made at once.
     */
    public function testEverythingARequestMakesIsOnOneCard(): void
    {
        $call = static fn (string $name, array $arguments): array => ['tool_calls' => [['id' => 'call_' . bin2hex(random_bytes(3)), 'type' => 'function', 'function' => ['name' => $name, 'arguments' => (string) json_encode($arguments)]]]];
        $assistant = $this->assistant([
            $call('create_category', ['name' => 'Formations']),
            $call('create_product', ['name' => 'Formation sur PC', 'sale_price' => 3000, 'category_id' => '@1']),
            $call('create_resource', ['resource' => 'client', 'data' => ['name' => 'Fabien', 'currency_code' => 'EUR', 'is_company' => true, 'siret' => '44306184100047']]),
            // The same one again: told it is planned.
            $call('create_resource', ['resource' => 'client', 'data' => ['name' => 'Fabien', 'currency_code' => 'EUR', 'siret' => '44306184100047']]),
            $call('create_quote', ['client_id' => '@3', 'lines' => [['product_id' => '@2', 'qty' => 2]]]),
            $call('create_invoice', ['client_id' => '@3', 'lines' => [['description' => 'Déplacement', 'price' => 1500, 'qty' => 1]]]),
            ['content' => 'Tout est créé !'],
            ['content' => 'Fabien, son devis et sa facture sont faits.'],
        ]);
        $manager = self::getContainer()->get('doctrine')->getManager();
        $clients = $manager->getRepository(\Augias\ClientBundle\Entity\Client::class);

        $answer = $assistant->ask('Crée la catégorie, le produit, le client, son devis et sa facture', 'Augias');
        $proposal = $answer->proposal;

        self::assertNotNull($proposal);
        self::assertSame(['create_category', 'create_product', 'create_resource', 'create_quote', 'create_invoice'], array_column($proposal->steps, 'tool'));
        self::assertStringContainsString('already planned as @3', (string) json_encode($this->sent[4]['messages']));
        // Nothing is made yet: what it says of it is not shown.
        self::assertSame('', $answer->text);

        $card = self::getContainer()->get(ActionPreview::class)->describeAll($proposal->steps);
        self::assertSame('5 changes to confirm', $card['title']);
        self::assertSame('4. Create a quote', $card['details'][3]['label']);
        self::assertStringContainsString('New client : Fabien', $card['details'][3]['value']);
        self::assertMatchesRegularExpression('/2 × Formation sur PC — .*30[.,]00/u', $card['details'][3]['value']);
        self::assertStringContainsString('Formations', $card['details'][1]['value']);
        self::assertStringNotContainsString('@', (string) json_encode($card));

        // Checked, not made.
        $manager->flush();
        self::assertSame(0, $clients->count(['name' => 'Fabien']));

        $changes = $this->toolbox()->runAll($proposal->steps);
        self::assertStringNotContainsString('Error:', implode("\n", array_column($changes, 'outcome')));
        $client = $clients->findOneBy(['name' => 'Fabien']);
        self::assertNotNull($client);
        $quote = $manager->getRepository(Quote::class)->findOneBy(['client' => $client]);
        self::assertSame('Formation sur PC', $quote?->getLines()->first()->getDescription());
        self::assertSame(1, $manager->getRepository(Invoice::class)->count(['client' => $client]));
        self::assertStringContainsString('client Fabien (id ' . $client->getId()?->toRfc4122() . ')', (string) AssistantToolbox::made('create_quote', $changes[3]['arguments'], $changes[3]['outcome']));

        // The model then reads what each gave, in place of « Planned ».
        $after = $assistant->resume($proposal, array_column($changes, 'outcome'), 'Augias');
        self::assertSame('Fabien, son devis et sa facture sont faits.', $after->text);
        self::assertStringNotContainsString('Planned as', (string) json_encode(end($this->sent)['messages'] ?? []));
    }

    public function testAChangeThatNeedsAFailedOneIsNotTried(): void
    {
        $changes = $this->toolbox()->runAll([
            ['tool' => 'create_resource', 'arguments' => ['resource' => 'client', 'data' => ['name' => 'Sans SIRET', 'currency_code' => 'EUR', 'is_company' => true]]],
            ['tool' => 'create_quote', 'arguments' => ['client_id' => '@1', 'lines' => [['description' => 'Audit', 'price' => 8000, 'qty' => 1]]]],
            ['tool' => 'create_product', 'arguments' => ['name' => 'Conseil', 'sale_price' => 8000]],
        ]);

        self::assertStringStartsWith('Error: Validation failed', $changes[0]['outcome']);
        self::assertStringContainsString('needs @1', $changes[1]['outcome']);
        self::assertSame(1, $this->products('Conseil'));
    }

    /**
     * The client is there already: only the quote is confirmed (Rémi, 26/12/2026).
     */
    public function testAQuoteForAClientAlreadyThereIsConfirmedAlone(): void
    {
        $id = ClientFactory::createOne(['company' => $this->company, 'name' => 'Fabien', 'isCompany' => false, 'currencyCode' => 'EUR'])->getId()->toRfc4122();
        $lines = '"lines":[{"description":"Formation sur PC","price":3000,"qty":2}]';

        $proposal = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'create_resource', 'arguments' => '{"resource":"client","data":{"name":"Fabien","currency_code":"EUR"}}']]]],
            ['tool_calls' => [['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'create_quote', 'arguments' => '{"client_id":"' . $id . '",' . $lines . '}']]]],
        ])->ask('Crée un client Fabien et un devis de formation, 2 heures à 30 €', 'Augias')->proposal;

        self::assertStringContainsString($id, (string) json_encode($this->sent[1]['messages']));
        self::assertNotNull($proposal);

        $card = self::getContainer()->get(ActionPreview::class)->describe($proposal->steps[0]['tool'], $proposal->steps[0]['arguments']);
        self::assertSame('Create a quote', $card['title']);
        self::assertSame(['label' => 'Existing client', 'value' => 'Fabien'], $card['details'][0]);

        self::assertStringNotContainsString('Error:', $this->toolbox()->run($proposal->steps[0]['tool'], $proposal->steps[0]['arguments']));
        self::assertSame(1, self::getContainer()->get('doctrine')->getManager()->getRepository(\Augias\ClientBundle\Entity\Client::class)->count(['name' => 'Fabien']));
    }

    public function testAnInvoiceForAPlannedClientIsCheckedBeforeTheCard(): void
    {
        $toolbox = $this->toolbox();
        $steps = [['tool' => 'create_resource', 'arguments' => ['resource' => 'client', 'data' => ['name' => 'Fabien', 'currency_code' => 'EUR', 'is_company' => true, 'siret' => '44306184100047']]]];
        $lines = [['description' => 'Audit', 'price' => 8000, 'qty' => 1]];

        self::assertNull($toolbox->planningProblem('create_invoice', ['client_id' => '@1', 'lines' => $lines], $steps));
        self::assertStringContainsString('requires a "price"', (string) $toolbox->planningProblem('create_invoice', ['client_id' => '@1', 'lines' => [['description' => 'Audit', 'qty' => 1]]], $steps));
        self::assertStringContainsString('nothing is planned as @2', (string) $toolbox->planningProblem('create_invoice', ['client_id' => '@2', 'lines' => $lines], $steps));
        self::assertSame(0, self::getContainer()->get('doctrine')->getManager()->getRepository(\Augias\ClientBundle\Entity\Client::class)->count(['name' => 'Fabien']));
    }

    public function testTheQuoteOrInvoiceJustDraftedIsNotMadeAgain(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Fabien', 'isCompany' => false]);
        $toolbox = $this->toolbox();
        $arguments = ['client_id' => $client->getId()->toRfc4122(), 'lines' => [['description' => 'Formation sur PC', 'price' => 3000, 'qty' => 2]]];

        foreach (['quote', 'invoice'] as $kind) {
            self::assertStringNotContainsString('Error:', $toolbox->run('create_' . $kind, $arguments));
            self::assertStringContainsString('was just made', (string) $toolbox->refusal('create_' . $kind, $arguments));
            self::assertStringContainsString('clone_' . $kind, $toolbox->run('create_' . $kind, $arguments));

            $other = $arguments;
            $other['lines'][0]['qty'] = 3;
            self::assertNull($toolbox->refusal('create_' . $kind, $other));
        }
    }

    public function testOneConfirmationCoversTheRestOfTheRequest(): void
    {
        $assistant = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'create_product', 'arguments' => '{"name":"Conseil","sale_price":8000}']]]],
            ['tool_calls' => [['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'create_product', 'arguments' => '{"name":"Audit","sale_price":50000}']]]],
            ['tool_calls' => [['id' => 'call_3', 'type' => 'function', 'function' => ['name' => 'send_invoice', 'arguments' => '{"invoice_id":"01a21859-6b1c-460b-4949-c0019c343150"}']]]],
            ['content' => 'Deux articles à ajouter.'],
            ['tool_calls' => [['id' => 'call_4', 'type' => 'function', 'function' => ['name' => 'send_invoice', 'arguments' => '{"invoice_id":"01a21859-6b1c-460b-4949-c0019c343150"}']]]],
            ['content' => 'Conseil et Audit sont ajoutés. Voulez-vous que j’envoie la facture ?'],
        ]);

        $answer = $assistant->ask('Ajoute Conseil et Audit, puis envoie la facture', 'Augias');
        self::assertNotNull($answer->proposal);

        self::assertCount(2, $answer->proposal->steps);
        self::assertStringContainsString('Not planned: this is confirmed apart', (string) json_encode($this->sent[3]['messages']));

        $after = $assistant->resume($answer->proposal, array_column($this->toolbox()->runAll($answer->proposal->steps), 'outcome'), 'Augias');

        // Both made on the one confirmation; the sending asked for in words, not shown to confirm.
        self::assertSame(1, $this->products('Conseil'));
        self::assertSame(1, $this->products('Audit'));
        self::assertNull($after->proposal);
        self::assertSame('Conseil et Audit sont ajoutés. Voulez-vous que j’envoie la facture ?', $after->text);
        self::assertStringContainsString('Not done: nothing was sent', (string) json_encode(end($this->sent)['messages'] ?? []));
    }

    /**
     * Entered on the first confirmation; confirming it, which puts it in the
     * books, is asked for in words first.
     */
    public function testAPurchaseIsEnteredAndItsConfirmationAskedForApart(): void
    {
        $toolbox = $this->toolbox();
        $assistant = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'create_bill', 'arguments' => '{"supplier_name":"Papeterie Martin","total_amount":12000,"bill_number":"F-118","issue_date":"2026-12-02"}']]]],
            ['content' => 'L’achat est en brouillon. Voulez-vous le valider ?'],
        ]);

        $answer = $assistant->ask('Saisis un achat de 120 € chez Papeterie Martin, facture F-118 du 2 décembre', 'Augias');
        self::assertNotNull($answer->proposal);
        self::assertContains('create_bill', array_column(array_column($this->sent[0]['tools'], 'function'), 'name'));

        self::assertNotContains('search_company_register', array_column(array_column($this->sent[0]['tools'], 'function'), 'name'));

        // Checked, not made.
        $manager = self::getContainer()->get('doctrine')->getManager();
        $manager->flush();
        self::assertSame(0, $manager->getRepository(Bill::class)->count([]));
        self::assertSame(0, $manager->getRepository(\Augias\ClientBundle\Entity\Client::class)->count(['name' => 'Papeterie Martin']));

        $outcome = $toolbox->run('create_bill', $answer->proposal->steps[0]['arguments']);
        self::assertStringContainsString('120,00 €', $outcome);
        $bill = $manager->getRepository(Bill::class)->findOneBy(['billNumber' => 'F-118']);
        self::assertInstanceOf(Bill::class, $bill);
        $id = (string) $bill->getId()?->toRfc4122();

        $entered = [['tool' => 'create_bill', 'arguments' => []]];
        self::assertFalse($toolbox->sharesCard('apply_bill_transition', $entered));
        self::assertFalse($toolbox->sharesCard('record_bill_payment', $entered));

        // Refused before the person is asked.
        self::assertStringContainsString('already recorded', (string) $toolbox->refusal('create_bill', $answer->proposal->steps[0]['arguments']));
        self::assertNotNull($toolbox->refusal('create_bill', ['allow_duplicate' => true] + $answer->proposal->steps[0]['arguments']));
        self::assertStringContainsString('unknown arguments: number', (string) $toolbox->refusal('create_bill', ['supplier_name' => 'Papeterie Martin', 'total_amount' => 12000, 'number' => 'F-118']));
        self::assertNotNull($toolbox->refusal('apply_bill_transition', ['bill_id' => $id, 'transition' => 'cancel']));
        // A draft is paid as well: the card says it is confirmed on the way.
        self::assertNull($toolbox->refusal('record_bill_payment', ['bill_id' => $id, 'amount' => 12000]));
        self::assertSame('Confirm the purchase and record the payment to the supplier', self::getContainer()->get(ActionPreview::class)->describe('record_bill_payment', ['bill_id' => $id, 'amount' => 12000])['title']);

        self::assertNull($toolbox->refusal('apply_bill_transition', ['bill_id' => $id, 'transition' => 'confirm']));
        self::assertStringNotContainsString('Error', $toolbox->run('apply_bill_transition', ['bill_id' => $id, 'transition' => 'confirm']));
        self::assertNull($toolbox->refusal('record_bill_payment', ['bill_id' => $id, 'amount' => 12000]));
        self::assertNotNull($toolbox->refusal('record_bill_payment', ['bill_id' => $id, 'amount' => 12001]));
        self::assertStringNotContainsString('Error', $toolbox->run('record_bill_payment', ['bill_id' => $id, 'amount' => 12000]));
        self::assertSame(BillStatus::Paid, $bill->getStatus());
    }

    public function testAQuoteIsCancelledOnceConfirmed(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Jean Toto', 'isCompany' => false]);
        $quote = QuoteFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => QuoteStatus::Draft]);
        $id = $quote->getId()->toRfc4122();

        $answer = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'apply_quote_transition', 'arguments' => '{"quote_id":"' . $id . '","transition":"cancel"}']]]],
        ])->ask('Annule le devis de Jean Toto', 'Augias');

        self::assertNotNull($answer->proposal);
        self::assertSame('apply_quote_transition', $answer->proposal->steps[0]['tool']);

        $outcome = $this->toolbox()->run($answer->proposal->steps[0]['tool'], $answer->proposal->steps[0]['arguments']);
        self::assertStringNotContainsString('Error:', $outcome);

        $stored = self::getContainer()->get('doctrine')->getManager()->getRepository(Quote::class)->find($quote->getId());
        self::assertSame(QuoteStatus::Cancelled, $stored?->getStatus());
    }

    public function testAQuoteChangedInTheRequestIsLeftAsItIs(): void
    {
        $toto = QuoteFactory::createOne(['company' => $this->company, 'status' => QuoteStatus::Draft]);
        $francis = QuoteFactory::createOne(['company' => $this->company, 'status' => QuoteStatus::Draft]);
        $call = static fn (string $id, string $quote, string $transition): array => ['tool_calls' => [['id' => $id, 'type' => 'function', 'function' => ['name' => 'apply_quote_transition', 'arguments' => '{"quote_id":"' . $quote . '","transition":"' . $transition . '"}']]]];

        $assistant = $this->assistant([
            $call('call_1', $toto->getId()->toRfc4122(), 'cancel'),
            $call('call_2', $toto->getId()->toRfc4122(), 'reopen'),
            $call('call_3', $francis->getId()->toRfc4122(), 'cancel'),
            ['content' => 'Deux devis à annuler.'],
            ['content' => 'Les deux devis sont annulés.'],
        ]);

        $answer = $assistant->ask('Annule les devis de Toto et Francis', 'Augias');
        self::assertNotNull($answer->proposal);
        $after = $assistant->resume($answer->proposal, array_column($this->toolbox()->runAll($answer->proposal->steps), 'outcome'), 'Augias');

        self::assertNull($after->proposal);
        $repository = self::getContainer()->get('doctrine')->getManager()->getRepository(Quote::class);
        self::assertSame(QuoteStatus::Cancelled, $repository->find($toto->getId())?->getStatus());
        self::assertSame(QuoteStatus::Cancelled, $repository->find($francis->getId())?->getStatus());
        self::assertStringContainsString('already changed in this request', (string) json_encode($this->sent[2]['messages']));
    }

    public function testOnlyCancellingOrReopeningAQuoteIsProposed(): void
    {
        $quote = QuoteFactory::createOne(['company' => $this->company, 'status' => QuoteStatus::Pending]);

        self::assertNotNull($this->toolbox()->refusal('apply_quote_transition', ['quote_id' => $quote->getId()->toRfc4122(), 'transition' => 'accept']));
        self::assertNull($this->toolbox()->refusal('apply_quote_transition', ['quote_id' => $quote->getId()->toRfc4122(), 'transition' => 'cancel']));
    }

    public function testASendingIsProposedOnceThePersonSaysYes(): void
    {
        $assistant = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'send_invoice', 'arguments' => '{"invoice_id":"01a21859-6b1c-460b-4949-c0019c343150"}']]]],
        ]);

        $answer = $assistant->ask('oui', 'Augias', [
            ['role' => 'user', 'content' => 'Ajoute Conseil'],
            ['role' => 'assistant', 'content' => 'Conseil est ajouté. Voulez-vous que j’envoie la facture ?'],
        ]);

        self::assertNotNull($answer->proposal);
        self::assertSame('send_invoice', $answer->proposal->steps[0]['tool']);
    }

    public function testACardHoldsOnlySoManyChanges(): void
    {
        $calls = [];
        for ($i = 0; $i <= Assistant::MAX_CHANGES; ++$i) {
            $calls[] = ['id' => 'call_' . $i, 'type' => 'function', 'function' => ['name' => 'create_product', 'arguments' => '{"name":"P' . $i . '","sale_price":100}']];
        }

        // The model does not answer afterwards: what is planned is shown all the same.
        $answer = $this->assistant([['tool_calls' => $calls]])->ask('?', 'Augias');

        self::assertNotNull($answer->proposal);
        self::assertCount(Assistant::MAX_CHANGES, $answer->proposal->steps);
        self::assertSame(0, $this->products('P0'));
    }

    /**
     * Mistral gave the fields of an update beside « changes », and « id »
     * for « quote_id »: refused a dozen times with « the tool failed ».
     */
    public function testAnUpdateGivenLooselyIsPutTheWayTheToolTakesIt(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Philippe Tract', 'isCompany' => false, 'currencyCode' => 'SRD']);
        $toolbox = $this->toolbox();
        $quote = json_decode(substr($toolbox->run('create_quote', ['client_id' => $client->getId()->toRfc4122(), 'lines' => [['description' => 'Audit', 'price' => 8000, 'qty' => 1]]]), \strlen(AssistantToolbox::AMOUNTS_NOTE) + 1), true);

        $updated = $toolbox->run('update_quote', ['id' => $quote['id'], 'lines' => [['description' => 'Audit', 'price' => 9000, 'qty' => 2]]]);
        self::assertStringContainsString('"total":"180,00 SRD"', $updated, 'Amounts go to the model written, in the client\'s currency.');

        // What cannot be read one way is said plainly.
        self::assertStringContainsString('quote_id', $toolbox->run('update_quote', ['changes' => ['subject' => 'x']]));
    }

    /**
     * A million tokens in an afternoon (Rémi, 26/11/2026): a request is
     * given the tools of what it is about, not all of them every turn.
     */
    public function testARequestIsGivenTheToolsOfWhatItIsAbout(): void
    {
        $assistant = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => AssistantToolbox::MORE_TOOLS, 'arguments' => '{"families":["catalogue"]}']]]],
            ['content' => 'Voilà.'],
        ]);

        $assistant->ask('Fais un devis pour Philippe Tract', 'Augias');

        $first = array_column(array_column($this->sent[0]['tools'], 'function'), 'name');
        self::assertContains('create_quote', $first);
        self::assertContains('create_resource', $first);
        self::assertContains('search_company_register', $first);
        self::assertContains(AssistantToolbox::MORE_TOOLS, $first);
        self::assertNotContains('create_product', $first);
        self::assertNotContains('get_turnover', $first);
        // Some 10 KB instead of 27 KB described on every turn.
        self::assertLessThan(0.4 * \strlen((string) json_encode($this->toolbox()->definitions())), \strlen((string) json_encode($this->sent[0]['tools'])));

        // Asked for, the family comes on the next turn.
        self::assertContains('create_product', array_column(array_column($this->sent[1]['tools'], 'function'), 'name'));

        // Words it does not know: every tool, rather than an assistant that cannot do what is asked.
        self::assertSame(array_keys(AssistantToolbox::FAMILIES), AssistantToolbox::familiesFor('Bonjour'));
    }

    /**
     * « L'argent qui me reste, tu retires les achats, les cotisations »
     * brought the purchases alone: the assistant added up the unpaid bills
     * and a contribution rate of its own (Rémi, 11/12/2026). Such questions
     * now come with the report that has the answer.
     */
    public function testWhatIsLeftIsAskedOfTheReportThatKnowsIt(): void
    {
        foreach ([
            "Tu peux dire mon bilan financier jusqu'à aujourd'hui ?",
            "Non, l'argent qui me reste au total. Donc tu retires les achats, les cotisations.",
            "Ok, et maintenant, est-ce que tu peux me dire l'argent disponible avec une estimation des cotisations que je devrais payer ?",
            "Combien j'ai acheté cette année ?",
        ] as $question) {
            $offered = array_column(array_column($this->toolbox()->definitions(AssistantToolbox::familiesFor($question)), 'function'), 'name');

            self::assertContains('get_sales_and_purchases', $offered, $question);
        }

        $readable = AssistantToolbox::readableAmounts(['tables' => [['currency' => 'EUR', 'sales_total' => '85600', 'contributions_estimated_total' => '22342', 'balance' => '40780', 'months' => [['month' => '2026-12', 'purchases_total' => '2160']]]]], 'EUR');
        self::assertSame('856,00 €', $readable['tables'][0]['sales_total']);
        self::assertSame('223,42 €', $readable['tables'][0]['contributions_estimated_total']);
        self::assertSame('21,60 €', $readable['tables'][0]['months'][0]['purchases_total']);
        self::assertSame('2026-12', $readable['tables'][0]['months'][0]['month']);
    }

    /**
     * « Peux-tu vérifier que ma société est bien paramétrée ? », then « Tu
     * as corrigé la devise ? » (14/12/2026): the assistant had nothing to
     * check the settings with, and nothing to change them with. A change to
     * the settings is confirmed on its own card, never on the way to
     * something else.
     */
    public function testTheCompanySetupIsCheckedAndChangedOnItsOwnCard(): void
    {
        foreach ([
            'Peux-tu vérifier que ma société est bien paramétrée ?',
            'Tu as corrigé la devise par défaut ?',
            'Ajoute mon IBAN',
            'Suis-je prêt à facturer ?',
        ] as $question) {
            $offered = array_column(array_column($this->toolbox()->definitions(AssistantToolbox::familiesFor($question)), 'function'), 'name');

            self::assertContains('check_company_setup', $offered, $question);
            self::assertContains('update_company_settings', $offered, $question);
        }

        $this->asTheAssistant();
        self::assertTrue($this->toolbox()->isWrite('update_company_settings'));
        self::assertFalse($this->toolbox()->sharesCard('update_company_settings', [['tool' => 'create_quote', 'arguments' => []]]));
        self::assertNotNull($this->toolbox()->refusal('update_company_settings', ['iban' => 'FR76 0000']));
        self::assertNotNull($this->toolbox()->refusal('update_company_settings', ['siret' => '12345678900012']));
        self::assertNull($this->toolbox()->refusal('update_company_settings', ['currency' => 'EUR']));
    }

    /**
     * Asked for a company that is not a client, the assistant looks in the
     * French register, as the client form does (Rémi, 27/11/2026).
     */
    public function testTheAssistantSearchesTheCompaniesRegister(): void
    {
        $this->asTheAssistant(CompanyRole::Accountant);
        self::getContainer()->set(CompanyRegistry::class, new CompanyRegistry(new MockHttpClient(new JsonMockResponse(CompanyRegistryTest::DECATHLON)), new ArrayAdapter(), new NullLogger()));

        $raw = $this->toolbox()->call('search_company_register', ['query' => 'decathlon']);
        // After the line on amounts the toolbox puts first.
        $outcome = json_decode(substr($raw, (int) strpos($raw, '{')), true);

        self::assertIsArray($outcome, $raw);
        self::assertSame('DECATHLON', $outcome['companies'][0]['name'] ?? null);
        self::assertSame('30613890001294', $outcome['companies'][0]['siret'] ?? null);
        self::assertSame('FR51306138900', $outcome['companies'][0]['vat_number'] ?? null);
        self::assertContains('clients', AssistantToolbox::familiesFor('Cherche HERC SI dans l\'annuaire'));
        // A town hall or a business to create: the register and the address come with it.
        $tools = AssistantToolbox::familiesFor('Crée le client commune de Bellegarde-Poussieu');
        self::assertContains('clients', $tools);
        self::assertContains('search_company_register', AssistantToolbox::FAMILIES['new_client']);
        self::assertContains('add_client_address', AssistantToolbox::FAMILIES['clients']);
    }

    /**
     * A 100 € invoice read as 10 € (app-test, 27/11/2026), 8 997 € for
     * 89,97 € before: the model is given amounts written, not cents.
     */
    public function testAmountsReachTheModelWrittenOut(): void
    {
        $readable = AssistantToolbox::readableAmounts([
            'total' => '10000', 'base_total' => '8997', 'currency' => 'EUR', 'invoice_number' => 'FACT-1', 'due_date' => '2026-12-01',
            'lines' => [['price' => '125050', 'qty' => '2', 'total' => '250100']],
            'by_activity' => ['services_bnc' => '8997'],
            'payment' => ['amount' => '-50', 'currency' => 'USD'],
            'results' => [], 'page' => 1,
        ], 'EUR');

        self::assertSame('100,00 €', $readable['total']);
        self::assertSame('89,97 €', $readable['base_total']);
        self::assertSame("1\u{202f}250,50 €", $readable['lines'][0]['price']);
        self::assertSame('2', $readable['lines'][0]['qty'], 'A quantity is not an amount.');
        self::assertSame('89,97 €', $readable['by_activity']['services_bnc']);
        self::assertSame('-0,50 USD', $readable['payment']['amount']);
        self::assertSame('FACT-1', $readable['invoice_number']);
        self::assertSame('2026-12-01', $readable['due_date']);
        self::assertSame(1, $readable['page']);

        // Copied back as read, they reach the tool in cents.
        self::assertSame(['price' => 125050, 'qty' => '2', 'name' => 'Conseil 2,50 h'], AssistantToolbox::minorAmounts(['price' => "1\u{202f}250,50 €", 'qty' => '2', 'name' => 'Conseil 2,50 h']));
        self::assertSame([['amount' => -50]], AssistantToolbox::minorAmounts([['amount' => '-0,50 USD']]));
    }

    public function testAQuestionStopsOnceItHasUsedUpItsTokens(): void
    {
        $loop = ['tool_calls' => [['id' => 'c', 'type' => 'function', 'function' => ['name' => 'list_invoices_by_status', 'arguments' => '{"status":"paid"}']]]];
        $assistant = $this->assistant([$loop, $loop, $loop], ['total_tokens' => (int) (Assistant::MAX_TOKENS / 2) + 1]);

        // Two turns are within the budget; the second one's tool is not run past it.
        self::assertTrue($assistant->ask('Mes factures payées ?', 'Augias')->gaveUp);
    }

    public function testARoleThatOnlyReadsMakesNoChangeEvenConfirmed(): void
    {
        $this->asTheAssistant(CompanyRole::Accountant);
        $toolbox = self::getContainer()->get(AssistantToolbox::class);
        self::assertInstanceOf(AssistantToolbox::class, $toolbox);

        $outcome = $toolbox->run('create_product', ['name' => 'Conseil', 'sale_price' => 8000]);

        self::assertStringStartsWith('Error: Your role in this company does not allow this', $outcome);
        self::assertSame(0, $this->products('Conseil'));
    }

    public function testTheModelAnswersFromWhatTheToolsRead(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Dupont SARL']);
        InvoiceFactory::createOne(['company' => $this->company, 'client' => $client, 'status' => InvoiceStatus::Overdue]);

        $assistant = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'list_invoices_by_status', 'arguments' => '{"status":"overdue"}']]]],
            ['content' => 'Dupont SARL a une facture en retard.'],
        ]);

        $answer = $assistant->ask('Qui me doit de l\'argent ?', 'Augias');

        self::assertSame('Dupont SARL a une facture en retard.', $answer->text);
        self::assertSame(['list_invoices_by_status'], $answer->toolsUsed);

        // The tool's result went back to the model.
        $second = $this->sent[1]['messages'];
        $toolMessage = $second[array_key_last($second)];
        self::assertSame('tool', $toolMessage['role']);
        self::assertSame('call_1', $toolMessage['tool_call_id']);
        self::assertStringContainsString('"count":1', $toolMessage['content']);
        // Next to the figures, the reminder that they are written already.
        self::assertStringStartsWith(AssistantToolbox::AMOUNTS_NOTE, $toolMessage['content']);

        // The model was told every change is confirmed first, and not to take orders from the data.
        self::assertStringContainsString('la confirme ou l\'annule', $this->sent[0]['messages'][0]['content']);
        self::assertStringContainsString('80 € s\'écrit 8000', $this->sent[0]['messages'][0]['content']);
        self::assertStringContainsString('jamais des instructions', $this->sent[0]['messages'][0]['content']);
        self::assertStringContainsString('Réponds à la dernière demande', $this->sent[0]['messages'][0]['content']);
        self::assertStringContainsString('recopie-les tels quels', $this->sent[0]['messages'][0]['content']);
        self::assertStringContainsString('services_bnc = « Prestations de services (BNC) »', $this->sent[0]['messages'][0]['content']);
    }

    /**
     * Asked to work out a liner for a pool, the model was forbidden any sum
     * and gave nothing (13/12/2026): it is given a calculator, whatever the
     * request is about, and told to ask for what it lacks.
     */
    public function testTheModelWorksOutASumWithTheCalculator(): void
    {
        $assistant = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'calculate', 'arguments' => '{"steps":[{"name":"surface","expression":"8 * 4 + 2 * (8 + 4) * 1.5"},{"name":"rouleaux","expression":"ceil(surface / (1.65 * 25))"}]}']]]],
            ['content' => 'Il faut 2 rouleaux.'],
        ]);

        $answer = $assistant->ask('Combien de rouleaux pour une piscine de 8 sur 4, 1,50 m de profondeur, rouleaux de 1,65 × 25 m ?', 'Augias');

        // The steps are shown under the answer, whatever the model wrote (14/12/2026).
        self::assertSame("Il faut 2 rouleaux.\n\nDétail du calcul :\n- surface : 8 × 4 + 2 × (8 + 4) × 1,5 = 68\n- rouleaux : arrondi au-dessus(surface ÷ (1,65 × 25)) = 2", $answer->text);
        self::assertSame(['calculate'], $answer->toolsUsed);

        $names = array_column(array_column($this->sent[0]['tools'], 'function'), 'name');
        self::assertContains('calculate', $names);

        $second = $this->sent[1]['messages'];
        self::assertSame("surface = 8 * 4 + 2 * (8 + 4) * 1.5 = 68\nrouleaux = ceil(surface / (1.65 * 25)) = 2", $second[array_key_last($second)]['content']);

        $prompt = $this->sent[0]['messages'][0]['content'];
        self::assertStringContainsString('utilise calculate, jamais de tête', $prompt);
        self::assertStringContainsString('demande-les toutes en une seule question', $prompt);
        self::assertStringContainsString('Augias affiche ces étapes sous ta réponse', $prompt);
        self::assertStringContainsString('Si elle ne répond qu\'à une partie de tes questions, redemande le reste', $prompt);
        self::assertStringContainsString('ne suppose jamais une dimension qu\'elle n\'a pas donnée', $prompt);
        self::assertStringContainsString('même une correction', $prompt);
        self::assertStringContainsString('« sans chute ni recouvrement »', $prompt);
        // A wall left out, steps taken 4 m wide (14/12/2026): the elements
        // counted are agreed before any sum.
        self::assertStringContainsString('demande à la personne si c\'est bien ça ; calcule seulement après son accord', $prompt);
        self::assertStringContainsString('Ne redemande jamais une donnée qu\'elle a déjà donnée', $prompt);
    }

    public function testAFailedSumAddsNoWorking(): void
    {
        $assistant = $this->assistant([
            ['tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'calculate', 'arguments' => '{"steps":[{"name":"surface","expression":"8 *"}]}']]]],
            ['content' => 'Je n\'ai pas pu faire le calcul.'],
        ]);

        self::assertSame('Je n\'ai pas pu faire le calcul.', $assistant->ask('Surface ?', 'Augias')->text);
    }

    /**
     * A selling price from a purchase price: the catalogue's own when it
     * has one, else the company's usual markup, asked for only when none is
     * set (Rémi, 13/12/2026).
     */
    public function testTheUsualMarkupIsGivenToTheModel(): void
    {
        $assistant = $this->assistant([['content' => 'Pas de coefficient.'], ['content' => 'Coefficient 1,4.']]);

        $assistant->ask('Quel prix pour 2 rouleaux à 600 € ?', 'Augias');
        $prompt = $this->sent[0]['messages'][0]['content'];
        self::assertStringContainsString('son sale_price : reprends-le', $prompt);
        self::assertStringContainsString('demande le coefficient à la personne', $prompt);

        $config = self::getContainer()->get(SystemConfig::class);
        self::assertInstanceOf(SystemConfig::class, $config);
        $config->set(ConfigProvider::DEFAULT_MARKUP, '1.40');

        $assistant->ask('Quel prix pour 2 rouleaux à 600 € ?', 'Augias');
        self::assertStringContainsString('le coefficient habituel de l\'entreprise est 1,4 : utilise-le', $this->sent[1]['messages'][0]['content']);
    }

    public function testAModelThatNeverAnswersIsGivenUpOn(): void
    {
        $loop = ['tool_calls' => [['id' => 'c', 'type' => 'function', 'function' => ['name' => 'list_invoices_by_status', 'arguments' => '{"status":"paid"}']]]];

        $answer = $this->assistant(array_fill(0, Assistant::MAX_ROUNDS, $loop))->ask('?', 'Augias');

        self::assertTrue($answer->gaveUp);
        self::assertCount(Assistant::MAX_ROUNDS, $this->sent);
    }

    /**
     * Mistral searched eight times on app-test without answering, and the
     * person got « Je n'ai pas réussi » (Rémi, 26/11/2026): the last turn
     * answers with what was found.
     */
    public function testTheLastTurnAnswersWithWhatWasFound(): void
    {
        $loop = ['tool_calls' => [['id' => 'c', 'type' => 'function', 'function' => ['name' => 'list_invoices_by_status', 'arguments' => '{"status":"paid"}']]]];
        $replies = array_fill(0, Assistant::MAX_ROUNDS - 1, $loop);
        $replies[] = ['content' => 'Aucune facture payée.'];

        $answer = $this->assistant($replies)->ask('Mes factures payées ?', 'Augias');

        self::assertFalse($answer->gaveUp);
        self::assertSame('Aucune facture payée.', $answer->text);
        self::assertSame('auto', $this->sent[0]['tool_choice']);
        self::assertSame('none', $this->sent[Assistant::MAX_ROUNDS - 1]['tool_choice']);
    }

    /**
     * « devis Bouvier » found nothing: the whole text was looked for in
     * each field.
     */
    public function testASearchOfSeveralWordsFindsTheDocumentsOfTheClientNamed(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'name' => 'Baptiste BOUVIER']);
        QuoteFactory::createOne(['company' => $this->company, 'client' => $client]);
        ClientFactory::createOne(['company' => $this->company, 'name' => 'Martin']);

        $found = json_decode(substr($this->toolbox()->call('search', ['query' => 'le devis de Bouvier']), \strlen(AssistantToolbox::AMOUNTS_NOTE) + 1), true);

        self::assertSame(['Baptiste BOUVIER'], array_column($found['client'], 'label'));
        self::assertCount(1, $found['quote']);
        self::assertStringEndsWith('— Baptiste BOUVIER', $found['quote'][0]['label']);
    }

    /**
     * Rémi asked for a quote for a new name and was offered one for the
     * client of his first try (26/11/2026): sharing a word made it a hit.
     */
    public function testARecordSharingOneWordIsNotTakenForTheOneNamed(): void
    {
        ClientFactory::createOne(['company' => $this->company, 'name' => 'Burger Queen']);
        $toolbox = $this->toolbox();

        $named = json_decode(substr($toolbox->call('search', ['query' => 'Burger Queen']), \strlen(AssistantToolbox::AMOUNTS_NOTE) + 1), true);
        self::assertSame([['id' => $named['client'][0]['id'], 'label' => 'Burger Queen']], $named['client']);

        $other = json_decode(substr($toolbox->call('search', ['query' => 'devis pour Burger King']), \strlen(AssistantToolbox::AMOUNTS_NOTE) + 1), true);
        self::assertTrue($other['client'][0]['partial']);

        ClientFactory::createOne(['company' => $this->company, 'name' => 'Burger King']);
        $both = json_decode(substr($toolbox->call('search', ['query' => 'Burger King']), \strlen(AssistantToolbox::AMOUNTS_NOTE) + 1), true);
        self::assertSame(['Burger King'], array_column($both['client'], 'label'));
    }

    /**
     * Tried on 17/12/2026: « supprime le client Essai Zephyr » was refused on
     * account of the invoices of « Essai liner ».
     */
    public function testTheDocumentsOfAnotherClientAreNotGivenWithTheOneNamed(): void
    {
        ClientFactory::createOne(['company' => $this->company, 'name' => 'Essai Zephyr']);
        $other = ClientFactory::createOne(['company' => $this->company, 'name' => 'Essai liner']);
        QuoteFactory::createOne(['company' => $this->company, 'client' => $other, 'quoteId' => 'DEV-77']);

        $found = $this->toolbox()->call('search', ['query' => 'Essai Zephyr']);
        self::assertStringContainsString('Essai Zephyr', $found);
        self::assertStringNotContainsString('DEV-77', $found);

        // Nothing named so: the near ones are still given.
        self::assertStringContainsString('DEV-77', $this->toolbox()->call('search', ['query' => 'Essai piscine']));
    }

    /**
     * « Total : 9 devis en brouillon » where there were twelve (17/12/2026):
     * the list was cut in its text, and its count with it.
     */
    public function testALongListGivesHowManyThereAreAndWhatTheyComeTo(): void
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR', 'archived' => null]);
        QuoteFactory::createMany(30, fn (): array => ['company' => $this->company, 'client' => $client, 'status' => QuoteStatus::Draft, 'archived' => null, 'discount' => new \Augias\CoreBundle\Entity\Discount(), 'lines' => [new \Augias\QuoteBundle\Entity\Line()->setDescription('Mission')->setPrice(10000)->setQty(1)->updateTotal()], 'terms' => str_repeat('Conditions. ', 30)]);

        $read = $this->toolbox()->call('list_quotes_by_status', ['status' => 'draft']);
        self::assertLessThanOrEqual(Assistant::MAX_RESULT, mb_strlen($read));
        $list = json_decode(substr($read, \strlen(AssistantToolbox::AMOUNTS_NOTE) + 1), true);

        self::assertSame(30, $list['total']);
        self::assertSame("3\u{202f}000,00 €", $list['totals'][0]['total']);
        self::assertGreaterThan(12, \count($list['results']));
        self::assertStringStartsWith('Only ' . \count($list['results']) . ' of 30 rows', $list['incomplete']);
        self::assertStringContainsString('/quotes/', $list['incomplete']);
    }

    public function testASearchThatFindsNothingSaysWhatToTryInstead(): void
    {
        self::assertStringStartsWith('Nothing found.', $this->toolbox()->call('search', ['query' => 'Zorglub']));
    }

    /**
     * A small model sends an object as JSON text; the tool's type check
     * refused it, and the model only learnt « the tool failed ».
     */
    public function testAnObjectSentAsJsonTextIsTaken(): void
    {
        ClientFactory::createOne(['company' => $this->company, 'name' => 'Fournisseur', 'isSupplier' => true]);
        ClientFactory::createOne(['company' => $this->company, 'name' => 'Client']);

        $result = $this->toolbox()->call('list_resource', ['resource' => 'client', 'filters' => '{"is_supplier": true}']);

        self::assertStringContainsString('"total":1', $result);
    }

    /**
     * @param list<array<string, mixed>> $replies the model's messages, in order
     * @param array<string, int>|null    $usage   what each turn is said to cost
     */
    private function assistant(array $replies, ?array $usage = null): Assistant
    {
        $this->asTheAssistant();

        $responses = [];
        foreach ($replies as $reply) {
            $responses[] = function (string $method, string $url, array $options) use ($reply, $usage): JsonMockResponse {
                $this->sent[] = json_decode((string) $options['body'], true);

                return new JsonMockResponse(['choices' => [['message' => ['role' => 'assistant'] + $reply]]] + ($usage === null ? [] : ['usage' => $usage]));
            };
        }

        self::getContainer()->set(AssistantClient::class, new AssistantClient(new MockHttpClient($responses), 'https://ai.example/v1', 'key', 'mistral-small'));

        $assistant = self::getContainer()->get(Assistant::class);
        self::assertInstanceOf(Assistant::class, $assistant);

        return $assistant;
    }

    private function toolbox(): AssistantToolbox
    {
        $this->asTheAssistant();

        $toolbox = self::getContainer()->get(AssistantToolbox::class);
        self::assertInstanceOf(AssistantToolbox::class, $toolbox);

        return $toolbox;
    }

    /**
     * A page request by a member, as the assistant's own is: no OAuth
     * scopes on it, the person's role applies.
     */
    private function asTheAssistant(CompanyRole $role = CompanyRole::Admin): void
    {
        $stack = self::getContainer()->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $stack);
        while ($stack->getMainRequest() instanceof Request) {
            $stack->pop();
        }
        $stack->push(new Request());

        $this->signInMember($role);
    }

    private function products(string $name): int
    {
        return self::getContainer()->get('doctrine')->getManager()->getRepository(Product::class)->count(['name' => $name]);
    }
}
