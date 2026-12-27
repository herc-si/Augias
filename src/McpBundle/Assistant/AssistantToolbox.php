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

namespace Augias\McpBundle\Assistant;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use Augias\BillBundle\Mcp\PurchaseTools;
use Augias\ClientBundle\Entity\Client;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Enum\InvoiceStatus;
use Augias\InvoiceBundle\Mcp\CreditNoteTools;
use Augias\InvoiceBundle\Mcp\InvoiceWriteTools;
use Augias\McpBundle\Mcp\Attribute\McpScopeRequired;
use Augias\McpBundle\Mcp\Tool\DocumentEditTools;
use Augias\McpBundle\Mcp\Tool\ResourceWriteTools;
use Augias\McpBundle\Security\McpOAuthAuthenticator;
use Augias\McpBundle\Security\McpScope;
use Augias\QuoteBundle\Entity\Quote;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Mcp\QuoteWriteTools;
use Augias\SettingsBundle\Mcp\CompanySetupTools;
use Doctrine\ORM\EntityManagerInterface;
use JsonException;
use Mcp\Capability\Registry;
use Mcp\Capability\Registry\ReferenceHandler;
use Mcp\Exception\RegistryException;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Tool;
use Mcp\Server\Builder;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionAttribute;
use ReflectionMethod;
use Stringable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Ulid;
use Throwable;
use function array_diff;
use function array_diff_key;
use function array_filter;
use function array_intersect;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_values;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function mb_strlen;
use function mb_strtolower;
use function str_contains;
use function str_ends_with;

/**
 * The MCP tools the built-in assistant may call: those that read, run as the
 * model asks, and a chosen few that write, run only once the person has
 * confirmed them (Assistant, AssistantMessagesAction).
 *
 * The assistant is the MCP server's own tools, called from inside Augias
 * rather than by an outside client (Rémi, 23/11/2026). The scopes it runs
 * with are set on the request, where McpScopeGuard reads them, and the
 * person's role still applies on top: an accountant's assistant writes
 * nothing, confirmed or not.
 *
 * @see \Augias\McpBundle\Tests\Assistant\AssistantTest
 */
final class AssistantToolbox
{
    /** What the assistant may do unasked: read, the figures included. */
    public const array SCOPES = [McpScope::Read->value, McpScope::Finance->value];

    /**
     * The tools that write and may be proposed (Rémi, 24/11/2026: drafts,
     * catalogue, clients and contacts, sending and payments; 08/12/2026:
     * entering, confirming and paying a purchase; 17/12/2026: credit notes,
     * and deleting what nothing came of). Using a credit note, answers to
     * suppliers, taxes and the books stay out of reach.
     */
    public const array WRITE_TOOLS = [
        'create_quote', 'update_quote', 'clone_quote', 'convert_quote_to_invoice', 'create_deposit_invoice', 'apply_quote_transition',
        'create_invoice', 'update_invoice', 'clone_invoice',
        'create_product', 'update_product', 'create_category', 'update_category',
        'create_resource', 'update_resource', 'add_contact', 'add_client_address', 'update_client_address', 'add_client_tax_identifier',
        'send_quote', 'send_invoice', 'send_invoice_reminder', 'record_payment',
        'create_bill', 'apply_bill_transition', 'record_bill_payment',
        // update_bill: a supplier credit note in draft only, see refusal().
        'create_credit_note', 'update_credit_note', 'issue_credit_note', 'send_credit_note', 'update_bill',
        // Drafts, and clients or suppliers without any document, see refusal().
        'delete_document', 'delete_resource',
        // Contact details, address, bank details, currency, default terms
        // and markup (14/12/2026: « tu as corrigé la devise ? »).
        'update_company_settings',
    ];

    /**
     * The writes that go out of Augias or into the books — an e-mail to a
     * client, a payment recorded, a purchase confirmed, a credit note issued — or
     * cannot be undone, and are not put on a card with other changes, see
     * sharesCard(). The company's settings too: an IBAN
     * printed on every invoice is not changed on the way to something else.
     */
    public const array CONFIRMED_EACH = ['send_quote', 'send_invoice', 'send_invoice_reminder', 'record_payment', 'apply_bill_transition', 'record_bill_payment', 'issue_credit_note', 'send_credit_note', 'delete_document', 'delete_resource', 'update_company_settings'];

    /**
     * Those of them shown to confirm straight after another change, rather
     * than asked for in words first: nobody deletes on the way to something
     * else.
     */
    public const array CARD_EACH = ['delete_document', 'delete_resource'];

    /** The quote transitions offered here. */
    private const array QUOTE_TRANSITIONS = ['cancel', 'reopen'];

    /** Parameters left out of what the model is shown: refused here anyway. */
    private const array HIDDEN_PARAMETERS = ['create_bill' => ['allow_duplicate']];

    /** Said otherwise here, where the tool does less. */
    private const array DESCRIPTIONS = [
        'create_bill' => 'Enter a purchase (supplier invoice) as a draft: supplier_id or supplier_name, total incl. tax and VAT in the minor unit, the supplier\'s invoice number and dates. kind "credit_note" for a credit note received from a supplier (amounts positive), with credited_bill_id for the purchase it corrects. Not to confirm or pay one that is recorded: see apply_bill_transition and record_bill_payment.',
        'update_bill' => 'Change a supplier credit note (a purchase of kind "credit_note") still in draft: changes is an object with any of bill_number, issue_date, due_date, received_date, total_amount, tax_amount (minor unit), notes. Nothing else is changed with it.',
        'delete_document' => 'Delete a draft: kind invoice, quote, credit_note or bill (a purchase), and its id. Anything issued is kept.',
        'delete_resource' => 'Delete a client or a supplier (resource "client") without any document, given its id. One with documents is refused.',
        'apply_bill_transition' => 'Confirm a draft purchase (transition "confirm"), given its id, without paying it. Paid already: record_bill_payment instead, which confirms it too.',
    ];

    /** What create_resource and update_resource may touch here. */
    private const array RESOURCES = ['client', 'contact'];

    /**
     * Said in a client's data to create it although another one has its name:
     * two people may share one, but only the person can tell. Shown on the card.
     */
    public const string HOMONYM = 'homonym';

    /** What an earlier change of the same card will make, in place of its id. */
    private const string REFERENCE = '/^@(\d+)$/';

    /** Seconds during which a draft with the same client and lines is taken for the same request made twice. */
    private const int SAME_DRAFT_FOR = 3600;

    /** The kinds of document deleted here, in draft. */
    private const array DELETABLE = ['invoice', 'quote', 'credit_note', 'bill'];

    /** Put before every result, next to the figures it is about. */
    public const string AMOUNTS_NOTE = 'Montants déjà écrits en euros (ou dans leur devise) : recopie-les tels quels. Pour écrire, donne-les en centimes : 100,00 € = 10000.';

    /**
     * The fields that hold an amount in the minor unit, by the words of
     * their name; ids, dates, counts and rates are not.
     */
    private const string AMOUNT_FIELD = '/(^|_)(total|amount|balance|price|outstanding|turnover|money|due|net|remaining|tax|debit|credit|ceiling|paid)(_|$)/';

    private const string NOT_AMOUNT_FIELD = '/(_id|(?<!_to)_date|_on|_at|_number|_count|_rate|_percent|_percentage)$/';

    /** The page of each list, see listPage(). */
    private const array LIST_PAGES = [
        'list_invoices_by_status' => '_invoices_index',
        'list_overdue_invoices' => '_invoices_index',
        'list_recurring_invoices' => '_invoices_index_recurring',
        'list_quotes_by_status' => '_quotes_index',
        'list_unpaid_bills' => '_bills_index',
        'search_products' => '_catalog_index',
    ];

    private const array RESOURCE_PAGES = [
        'invoice' => '_invoices_index',
        'recurring_invoice' => '_invoices_index_recurring',
        'quote' => '_quotes_index',
        'credit_note' => '_credit_notes_index',
        'client' => '_clients_index',
        'payment' => '_payments_index',
        'bill' => '_bills_index',
        'product' => '_catalog_index',
    ];

    private readonly ReferenceHandler $handler;

    private bool $built = false;

    public function __construct(
        #[Autowire(service: 'mcp.registry')]
        private readonly Registry $registry,
        #[Autowire(service: 'mcp.server.builder')]
        private readonly Builder $builder,
        #[AutowireLocator('mcp.tool')]
        ContainerInterface $tools,
        private readonly RequestStack $requestStack,
        private readonly LoggerInterface $logger,
        private readonly ResourceWriteTools $resources,
        private readonly QuoteWriteTools $quotes,
        private readonly InvoiceWriteTools $invoices,
        private readonly PurchaseTools $purchases,
        private readonly CreditNoteTools $creditNotes,
        private readonly DocumentEditTools $documents,
        private readonly CompanySetupTools $settings,
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
        private readonly ClockInterface $clock,
    ) {
        $this->handler = new ReferenceHandler($tools);
    }

    /**
     * The tools a request is given, by family: all 49 described cost some
     * 7 500 tokens on every turn, and a million tokens went in an afternoon
     * of tries (Rémi, 26/11/2026). The core is always there; a family comes
     * with the words of the request, or when the model asks for it
     * (MORE_TOOLS). A tool not in any family is in « finance ».
     *
     * @var array<string, list<string>>
     */
    public const array FAMILIES = [
        // « Comment faire… ? » is asked about anything.
        'core' => ['search_documentation', 'search', 'get_resource', 'list_resource', 'get_company_info', 'get_document_links', 'list_workflow_transitions'],
        'quotes' => ['list_quotes_by_status', 'create_quote', 'update_quote', 'apply_quote_transition', 'clone_quote', 'convert_quote_to_invoice', 'create_deposit_invoice', 'send_quote', 'search_products', 'list_tax_rates'],
        'invoices' => ['list_invoices_by_status', 'list_overdue_invoices', 'list_recurring_invoices', 'create_invoice', 'update_invoice', 'clone_invoice', 'create_deposit_invoice', 'send_invoice', 'send_invoice_reminder', 'record_payment', 'list_payment_methods', 'search_products', 'list_tax_rates', 'record_bill_payment'],
        // With what is left after them: « l'argent qui me reste, tu retires
        // les achats » brought the purchases alone, and the unpaid bills
        // were taken for all of them (11/12/2026).
        'purchases' => ['create_bill', 'apply_bill_transition', 'record_bill_payment', 'list_unpaid_bills', 'list_received_invoices', 'list_categories', 'get_sales_and_purchases'],
        'credit_notes' => ['create_credit_note', 'update_credit_note', 'issue_credit_note', 'send_credit_note', 'create_bill', 'update_bill', 'apply_bill_transition', 'list_invoices_by_status', 'list_tax_rates'],
        'deletion' => ['delete_document', 'delete_resource'],
        // What a document for a client not yet there needs: the rest of « clients » only when asked.
        'new_client' => ['create_resource', 'add_contact', 'search_company_register'],
        'clients' => ['search_company_register', 'create_resource', 'update_resource', 'add_contact', 'add_client_address', 'update_client_address', 'add_client_tax_identifier', 'list_client_tax_identifiers', 'get_client_summary', 'get_client_statement'],
        'catalogue' => ['search_products', 'create_product', 'update_product', 'create_category', 'update_category', 'list_categories', 'list_tax_rates'],
        'finance' => ['get_sales_and_purchases'],
        // « Vérifie que ma société est bien paramétrée » (14/12/2026).
        'settings' => ['check_company_setup', 'update_company_settings'],
    ];

    /** The words that bring a family, lower-cased, matched within the words of the request. */
    private const array FAMILY_WORDS = [
        'quotes' => ['devis', 'quote', 'estimat', 'proposition'],
        'invoices' => ['factur', 'invoice', 'acompte', 'relanc', 'paiement', 'payé', 'payée', 'paye', 'réglé', 'encaiss', 'impayé', 'retard', 'overdue', 'payment', 'paid', 'reminder'],
        'purchases' => ['achat', 'achet', 'fournisseur', 'reçu', 'dépense', 'supplier', 'purchase', 'expense'],
        'clients' => ['client', 'contact', 'adresse', 'siret', 'siren', 'e-mail', 'email', 'customer', 'address', 'annuaire', 'registre', 'sirene', 'register', 'entreprise', 'société', 'societe', 'commune', 'mairie', 'association'],
        // Not « avoir » alone, the verb of half the requests.
        'credit_notes' => ['un avoir', 'l\'avoir', 'l’avoir', 'd\'avoir', 'd’avoir', 'cet avoir', 'mon avoir', 'avoirs', 'avoir av', 'avoir de ', 'avoir sur', 'avoir pour', 'avoir fourn', 'avoir partiel', 'avoir total', 'annule la facture', 'annuler la facture', 'annuler une facture', 'annule facture', 'rembours', 'ristourne', 'credit note', 'refund'],
        'deletion' => ['supprim', 'efface', 'corbeille', 'delete', 'remove', 'erase'],
        'catalogue' => ['produit', 'catalogue', 'article', 'prestation', 'tarif', 'catégorie', 'product', 'catalog', 'category'],
        'settings' => ['paramètr', 'paramétr', 'paramet', 'réglage', 'reglage', 'configur', 'setting', 'setup', 'iban', 'bic', 'rib', 'logo', 'numérot', 'numerot', 'devise', 'currency', 'coordonnées', 'mention', 'conditions', 'ma société', 'mon entreprise', 'ma boîte', 'siret', 'siren', 'prêt à factur', 'pret a factur', 'facturation électronique', 'e-facture', 'plateforme'],
        'finance' => ['chiffre', 'compta', 'tva', 'déclar', 'urssaf', 'banque', 'bancaire', 'trésorerie', 'revenu', 'livre', 'journal', 'reporting', 'turnover', 'revenue', 'bank', 'vat', 'accounting', 'ledger', 'financ', 'bilan', 'cotis', 'argent', 'reste', 'gagn', 'bénéf', 'benef', 'marge', 'impôt', 'impot', 'charges', 'résultat', 'resultat', 'rentab', 'profit', 'earn', 'contribution', 'cash'],
    ];

    /** The tool the model asks for more families with. */
    public const string MORE_TOOLS = 'more_tools';

    /**
     * The families the words of a request call for. None recognised: all of
     * them, rather than an assistant that cannot do what it is asked.
     *
     * @return list<string>
     */
    public static function familiesFor(string $text): array
    {
        $text = mb_strtolower($text);
        $families = [];

        foreach (self::FAMILY_WORDS as $family => $words) {
            foreach ($words as $word) {
                if (str_contains($text, $word)) {
                    $families[] = $family;

                    break;
                }
            }
        }

        if ($families === []) {
            return array_keys(self::FAMILIES);
        }

        // A document is for a client, who may not exist yet. Not a purchase:
        // create_bill takes the supplier's name, and the model given the
        // register picked a company of that name at random (08/12/2026).
        if (array_intersect($families, ['quotes', 'invoices']) !== [] && array_intersect($families, ['clients', 'purchases']) === []) {
            $families[] = 'new_client';
        }

        return ['core', ...$families];
    }

    /**
     * The family a tool is in, the first one listed.
     */
    public static function familyOf(string $name): string
    {
        foreach (self::FAMILIES as $family => $tools) {
            if (in_array($name, $tools, true)) {
                return $family;
            }
        }

        return in_array($name, [self::MORE_TOOLS, AssistantCalculator::TOOL], true) ? 'core' : 'finance';
    }

    /**
     * The tools offered to the model, as an OpenAI-compatible `tools` list:
     * those of the families given (all when none is), and the one to ask
     * for the others.
     *
     * @param list<string>|null $families
     *
     * @return list<array{type: 'function', function: array{name: string, description: string, parameters: array<string, mixed>}}>
     */
    public function definitions(?array $families = null): array
    {
        $definitions = [];

        foreach ($this->offeredTools() as $tool) {
            if ($families !== null && ! in_array(self::familyOf($tool->name), $families, true) && array_filter($families, static fn (string $family): bool => in_array($tool->name, self::FAMILIES[$family] ?? [], true)) === []) {
                continue;
            }

            $parameters = $tool->inputSchema;

            foreach (self::HIDDEN_PARAMETERS[$tool->name] ?? [] as $hidden) {
                unset($parameters['properties'][$hidden]);
            }

            $definitions[] = [
                'type' => 'function',
                'function' => [
                    'name' => $tool->name,
                    'description' => (string) (self::DESCRIPTIONS[$tool->name] ?? $tool->description) . ($this->isWrite($tool->name) ? ' (Writes: the person confirms it before it runs.)' : ''),
                    'parameters' => $parameters,
                ],
            ];
        }

        // Sums are asked about anything: always there.
        $definitions[] = AssistantCalculator::definition();

        $missing = array_values(array_diff(array_keys(self::FAMILIES), $families ?? array_keys(self::FAMILIES)));

        if ($missing !== []) {
            $definitions[] = [
                'type' => 'function',
                'function' => [
                    'name' => self::MORE_TOOLS,
                    'description' => 'Adds the tools of other families for this request: quotes, invoices (and payments, reminders), purchases (supplier invoices, received ones, their payments), credit_notes (to clients, and received from suppliers), deletion (drafts, clients and suppliers without documents), clients (and contacts, addresses, the French companies register; new_client only creates one), catalogue (products, categories), finance (turnover, books, VAT, bank), settings (check how the company is set up, change its contact and bank details, currency, default terms).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['families' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $missing]]],
                        'required' => ['families'],
                    ],
                ],
            ];
        }

        return $definitions;
    }

    /**
     * Whether the tool is one that writes and may be proposed.
     */
    public function isWrite(string $name): bool
    {
        return in_array($name, self::WRITE_TOOLS, true) && $this->isOffered($name);
    }

    /**
     * Whether a change goes on the same card as those already on it. What
     * goes out of Augias, into the books or cannot be undone is not mixed
     * with the rest; several of the same kind go together (three reminders,
     * three drafts to delete), each written on the card.
     *
     * @param list<array{tool: string, arguments: array<string, mixed>}> $steps
     */
    public function sharesCard(string $name, array $steps): bool
    {
        $first = $steps[0]['tool'] ?? $name;

        return $first === $name
            || (in_array($first, self::CARD_EACH, true) && in_array($name, self::CARD_EACH, true))
            || (! in_array($first, self::CONFIRMED_EACH, true) && ! in_array($name, self::CONFIRMED_EACH, true));
    }

    /**
     * Why a change cannot join those planned for the card, if it cannot.
     * What an earlier step will make is named by its place, « @1 », in
     * place of an id: checked here as far as it can be, and again when run.
     *
     * @param array<string, mixed>                                       $arguments
     * @param list<array{tool: string, arguments: array<string, mixed>}> $steps
     */
    public function planningProblem(string $name, array $arguments, array $steps): ?string
    {
        $client = $name === 'create_resource' && ($arguments['resource'] ?? null) === 'client' ? self::clientName($arguments) : '';

        foreach ($steps as $index => $step) {
            $same = $step['tool'] === $name && ($step['arguments'] === $arguments
                || ($client !== '' && ($step['arguments']['resource'] ?? null) === 'client' && self::clientName($step['arguments']) === $client && ($arguments['data'][self::HOMONYM] ?? false) !== true));

            if ($same) {
                return 'already planned as @' . ($index + 1) . ': go on with what is left of the request, or stop calling tools.';
            }
        }

        $references = self::references($arguments);

        if ($references === []) {
            return $this->refusal($name, $arguments);
        }

        foreach ($references as $reference) {
            if (! isset($steps[$reference - 1])) {
                return 'nothing is planned as @' . $reference . '.';
            }
        }

        $unknown = $this->unknownArguments($name, $arguments);

        if ($unknown !== null || ($name !== 'create_quote' && $name !== 'create_invoice')) {
            return $unknown;
        }

        return $this->plannedDocumentProblem($name, $arguments, $steps);
    }

    /**
     * Makes the changes of a confirmed card, in order. One that needs an
     * earlier one that failed is not tried.
     *
     * @param list<array{tool: string, arguments: array<string, mixed>}> $steps
     *
     * @return list<array{tool: string, arguments: array<string, mixed>, outcome: string}>
     */
    public function runAll(array $steps): array
    {
        $ids = [];
        $done = [];

        foreach ($steps as $index => $step) {
            $missing = array_filter(self::references($step['arguments']), static fn (int $reference): bool => ! isset($ids[$reference]));
            $arguments = self::resolved($step['arguments'], $ids);
            $outcome = $missing === [] ? $this->run($step['tool'], $arguments) : 'Error: not done, as it needs @' . implode(', @', $missing) . ', which failed.';
            $result = str_starts_with($outcome, 'Error:') ? null : self::decodedOutcome($outcome);

            if (is_string($result['id'] ?? null)) {
                $ids[$index + 1] = $result['id'];
            }

            $done[] = ['tool' => $step['tool'], 'arguments' => $arguments, 'outcome' => $outcome];
        }

        return $done;
    }

    /**
     * The arguments with each « @1 » replaced by what is given for it.
     *
     * @param array<mixed>      $arguments
     * @param array<int, mixed> $values
     *
     * @return array<string, mixed>
     */
    public static function resolved(array $arguments, array $values): array
    {
        /** @var array<string, mixed> */
        return array_map(static fn (mixed $value): mixed => match (true) {
            is_array($value) => self::resolved($value, $values),
            is_string($value) && preg_match(self::REFERENCE, $value, $match) === 1 => $values[(int) $match[1]] ?? $value,
            default => $value,
        }, $arguments);
    }

    /**
     * @param array<mixed> $arguments
     *
     * @return list<int>
     */
    private static function references(array $arguments): array
    {
        $found = [];

        array_walk_recursive($arguments, static function (mixed $value) use (&$found): void {
            if (is_string($value) && preg_match(self::REFERENCE, $value, $match) === 1) {
                $found[] = (int) $match[1];
            }
        });

        return array_values(array_unique($found));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private static function clientName(array $arguments): string
    {
        $name = $arguments['data']['name'] ?? null;

        return is_string($name) ? mb_strtolower(trim($name)) : '';
    }

    /**
     * A quote or an invoice for a client or with products of the same card:
     * checked with what they will be, so that the client is not made and its
     * quote then refused.
     *
     * @param array<string, mixed>                                       $arguments
     * @param list<array{tool: string, arguments: array<string, mixed>}> $steps
     */
    private function plannedDocumentProblem(string $name, array $arguments, array $steps): ?string
    {
        $decoded = $this->decodedArguments(['properties' => ['lines' => ['type' => 'array'], 'contact_ids' => ['type' => 'array'], 'invoice_taxes' => ['type' => 'array']]], $arguments);
        $client = null;

        if (is_string($decoded['client_id'] ?? null) && preg_match(self::REFERENCE, $decoded['client_id'], $match) === 1) {
            $step = $steps[(int) $match[1] - 1];

            if ($step['tool'] !== 'create_resource' || ($step['arguments']['resource'] ?? null) !== 'client' || ! is_array($step['arguments']['data'] ?? null)) {
                return $decoded['client_id'] . ' is not a client.';
            }

            $data = $step['arguments']['data'];
            unset($data[self::HOMONYM]);
            $client = $this->resources->unsavedClient($data);
        }

        $decoded['lines'] = self::plannedLines(is_array($decoded['lines'] ?? null) ? $decoded['lines'] : [], $steps);
        $decoded['contact_ids'] = array_values(array_filter(is_array($decoded['contact_ids'] ?? null) ? $decoded['contact_ids'] : [], static fn (mixed $id): bool => ! is_string($id) || preg_match(self::REFERENCE, $id) !== 1));

        return $name === 'create_quote' ? $this->quotes->creationProblem($decoded, $client) : $this->invoices->creationProblem($decoded, $client);
    }

    /**
     * The lines of a document, those of a product of the same card filled
     * with its name and price.
     *
     * @param array<mixed>                                               $lines
     * @param list<array{tool: string, arguments: array<string, mixed>}> $steps
     *
     * @return list<mixed>
     */
    public static function plannedLines(array $lines, array $steps): array
    {
        return array_values(array_map(static function (mixed $line) use ($steps): mixed {
            if (! is_array($line) || ! is_string($line['product_id'] ?? null) || preg_match(self::REFERENCE, $line['product_id'], $match) !== 1) {
                return $line;
            }

            $product = $steps[(int) $match[1] - 1]['arguments'] ?? [];
            unset($line['product_id']);

            return $line + array_filter(['description' => $product['name'] ?? null, 'price' => $product['sale_price'] ?? null], static fn (mixed $value): bool => $value !== null);
        }, $lines));
    }

    /**
     * @return array<mixed>
     */
    private static function decodedOutcome(string $outcome): array
    {
        $result = json_decode(str_replace(self::AMOUNTS_NOTE . "\n", '', $outcome), true);

        return is_array($result) ? $result : [];
    }

    /**
     * Runs one tool that only reads, as the model asked, and gives back what
     * to show it: the result, or why it could not run. Never throws.
     *
     * @param array<string, mixed> $arguments
     */
    public function call(string $name, array $arguments): string
    {
        if ($this->isWrite($name)) {
            return 'Error: "' . $name . '" writes and is only run once the person has confirmed it.';
        }

        if (! $this->isOffered($name)) {
            return 'Error: no read-only tool is called "' . $name . '". The assistant cannot change anything.';
        }

        return $this->execute($name, $arguments, self::SCOPES);
    }

    /**
     * Runs a tool that writes, once the person has confirmed it. Never throws.
     *
     * @param array<string, mixed> $arguments
     */
    public function run(string $name, array $arguments): string
    {
        if (! $this->isWrite($name)) {
            return 'Error: "' . $name . '" cannot be run by the assistant.';
        }

        $refusal = $this->refusal($name, $arguments);

        if ($refusal !== null) {
            return 'Error: ' . $refusal;
        }

        $outcome = $this->execute($name, $arguments, [...self::SCOPES, McpScope::Write->value]);

        // What a refused tool had begun to change is forgotten: the next step
        // of the card would save it along with its own.
        if (str_starts_with($outcome, 'Error:') && $this->entityManager->isOpen()) {
            $this->entityManager->clear();
        }

        return $outcome;
    }

    /**
     * The arguments of a change the model asks for, as it will be shown and
     * made: a client named and nothing more is a private individual, not a
     * business (which needs its SIRET) — the model asked three questions
     * about a client before proposing it (Rémi, 26/11/2026).
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    public function prepared(string $name, array $arguments): array
    {
        // Amounts copied as the model read them, back in cents for the check and the card.
        $arguments = self::minorAmounts($arguments);

        try {
            $arguments = $this->normalised($this->registry->getTool($name)->tool->inputSchema, $arguments);
        } catch (Throwable) {
            // An unknown tool: the call says so.
        }

        if ($name !== 'create_resource' || ! is_string($arguments['resource'] ?? null)) {
            return $arguments;
        }

        $data = $this->decodedArguments(['properties' => ['data' => ['type' => 'object']]], ['data' => $arguments['data'] ?? []])['data'];

        return ['data' => self::clientDefaults($arguments['resource'], is_array($data) ? $data : [])] + $arguments;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function clientDefaults(string $resource, array $data): array
    {
        if ($resource !== 'client' || \array_key_exists('is_company', $data)) {
            return $data;
        }

        $identified = array_filter([$data['siret'] ?? null, $data['siren'] ?? null, $data['vat_number'] ?? null], static fn (mixed $value): bool => is_string($value) && $value !== '');

        return ['is_company' => $identified !== []] + $data;
    }

    /**
     * A misnamed argument is dropped by the tool without a word: "number"
     * for "bill_number" entered a purchase without its number, past the
     * check for one already recorded (08/12/2026).
     *
     * @param array<string, mixed> $arguments
     */
    private function unknownArguments(string $name, array $arguments): ?string
    {
        try {
            $schema = $this->registry->getTool($name)->tool->inputSchema;
            $known = array_keys((array) ($schema['properties'] ?? []));
            // As the tool will be given them.
            $arguments = $this->normalised($schema, $arguments);
        } catch (Throwable) {
            // An unknown tool: the call says so.
            return null;
        }

        $unknown = array_diff(array_keys($arguments), $known);

        return $unknown === [] ? null : 'unknown arguments: ' . implode(', ', $unknown) . '. This tool takes: ' . implode(', ', array_diff($known, self::HIDDEN_PARAMETERS[$name] ?? [])) . '.';
    }

    /**
     * Why a write the model proposed is refused before it is even shown, if it is.
     *
     * @param array<string, mixed> $arguments
     */
    public function refusal(string $name, array $arguments): ?string
    {
        $unknown = $this->unknownArguments($name, $arguments);

        if ($unknown !== null) {
            return $unknown;
        }

        if (in_array($name, ['create_resource', 'update_resource'], true) && ! in_array($arguments['resource'] ?? null, self::RESOURCES, true)) {
            return 'here the assistant only creates and changes clients and contacts.';
        }

        // Checked before the person is asked: they confirm only what will go through.
        if ($name === 'create_resource' && is_string($arguments['resource'] ?? null)) {
            $data = $this->decodedArguments(['properties' => ['data' => ['type' => 'object']]], ['data' => $arguments['data'] ?? []])['data'];

            return $this->resourceProblem($arguments['resource'], is_array($data) ? $data : []);
        }

        // Only what can be undone: a cancelled quote is reopened as a draft
        // (Rémi, 26/11/2026: « annule les devis de Jean Toto »). Sending
        // goes through send_quote, the client's answer stays the person's.
        if ($name === 'apply_quote_transition' && ! in_array($arguments['transition'] ?? null, self::QUOTE_TRANSITIONS, true)) {
            return 'here the assistant only cancels a quote ("cancel") or reopens a cancelled one ("reopen").';
        }

        // Someone to send it to, before the person confirms the sending.
        if ($name === 'send_quote' && is_string($arguments['quote_id'] ?? null)) {
            return $this->quotes->sendingProblem($arguments['quote_id']);
        }

        if (in_array($name, ['send_invoice', 'send_invoice_reminder'], true) && is_string($arguments['invoice_id'] ?? null)) {
            return $this->invoices->sendingProblem($arguments['invoice_id']);
        }

        $id = static fn (string $key): string => is_scalar($arguments[$key] ?? null) ? (string) $arguments[$key] : '';

        if ($name === 'create_credit_note') {
            return $this->creditNotes->creationProblem($this->decodedArguments(['properties' => ['lines' => ['type' => 'array'], 'contact_ids' => ['type' => 'array']]], $arguments));
        }

        if (in_array($name, ['update_credit_note', 'issue_credit_note', 'send_credit_note'], true)) {
            return match ($name) {
                'update_credit_note' => $this->creditNotes->changeProblem($id('credit_note_id')),
                'issue_credit_note' => $this->creditNotes->issuingProblem($id('credit_note_id')),
                'send_credit_note' => $this->creditNotes->sendingProblem($id('credit_note_id')),
            };
        }

        if ($name === 'update_bill') {
            return $this->purchases->creditNoteChangeProblem($id('bill_id'));
        }

        if ($name === 'delete_document') {
            // A recurring invoice is deleted whatever its state: left to its screen.
            return in_array($arguments['kind'] ?? null, self::DELETABLE, true)
                ? $this->documents->deletionProblem($id('kind'), $id('id'))
                : 'here the assistant only deletes drafts: kind is invoice, quote, credit_note or bill.';
        }

        if ($name === 'delete_resource') {
            return ($arguments['resource'] ?? null) === 'client'
                ? $this->resources->clientDeletionProblem($id('id'))
                : 'here the assistant only deletes clients and suppliers (resource "client").';
        }

        if ($name === 'create_bill') {
            return match (true) {
                // For the person to judge, on the screen.
                ($arguments['allow_duplicate'] ?? false) !== false => 'here the assistant does not enter the same invoice twice: leave allow_duplicate out.',
                default => $this->purchases->creationProblem($arguments),
            };
        }

        if ($name === 'apply_bill_transition') {
            return ($arguments['transition'] ?? null) === 'confirm'
                ? $this->purchases->transitionProblem((string) ($arguments['bill_id'] ?? ''), 'confirm')
                : 'here the assistant only confirms a draft purchase ("confirm").';
        }

        if ($name === 'record_bill_payment' && is_scalar($arguments['amount'] ?? null)) {
            return $this->purchases->paymentProblem((string) ($arguments['bill_id'] ?? ''), (string) $arguments['amount']);
        }

        if ($name === 'update_company_settings') {
            return $this->settings->updateProblem($arguments);
        }

        if ($name === 'create_quote' || $name === 'create_invoice') {
            $decoded = $this->decodedArguments(['properties' => ['lines' => ['type' => 'array'], 'contact_ids' => ['type' => 'array'], 'invoice_taxes' => ['type' => 'array']]], $arguments);

            return ($name === 'create_quote' ? $this->quotes->creationProblem($decoded) : $this->invoices->creationProblem($decoded))
                ?? $this->draftJustMade($name, $decoded);
        }

        return null;
    }

    /**
     * What was made by a change, in a line for the model to read in the
     * requests that follow: the history only keeps what was said, and « non »
     * to « voulez-vous que je l'envoie ? » had the client and the quote of
     * the request before made again (Rémi, 26/12/2026). Null when it failed.
     *
     * @param array<string, mixed> $arguments
     */
    public static function made(string $name, array $arguments, string $outcome): ?string
    {
        if (str_starts_with($outcome, 'Error:')) {
            return null;
        }

        $result = self::decodedOutcome($outcome);
        $facts = [];

        foreach (['resource' => $arguments, 'kind' => $arguments, 'name' => $result, 'quote_number' => $result, 'invoice_number' => $result, 'bill_number' => $result, 'credit_note_number' => $result, 'total' => $result, 'status' => $result, 'id' => $result + $arguments] as $key => $from) {
            if (is_scalar($from[$key] ?? null) && (string) $from[$key] !== '') {
                // On one line, and short: a name is data, never more.
                $facts[] = $key . ' ' . mb_substr((string) preg_replace('/\s+/u', ' ', (string) $from[$key]), 0, 80);
            }
        }

        if (is_scalar($result['client']['name'] ?? null)) {
            $facts[] = 'client ' . mb_substr((string) preg_replace('/\s+/u', ' ', (string) $result['client']['name']), 0, 80) . (is_string($result['client']['id'] ?? null) ? ' (id ' . $result['client']['id'] . ')' : '');
        }

        return $name . ($facts === [] ? '' : ' : ' . implode(', ', $facts));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function resourceProblem(string $resource, array $data): ?string
    {
        $homonym = ($data[self::HOMONYM] ?? false) === true;
        unset($data[self::HOMONYM]);

        // The one already there first: what a new one would lack is beside the point.
        return ($resource === 'client' && ! $homonym ? $this->clientOfThatName($data['name'] ?? null) : null)
            ?? $this->resources->creationProblem($resource, self::clientDefaults($resource, $data));
    }

    /**
     * Why a client is not created straight away, when one has that name.
     */
    private function clientOfThatName(mixed $name): ?string
    {
        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        /** @var list<Client> $clients */
        $clients = $this->entityManager->getRepository(Client::class)->createQueryBuilder('c')
            ->where('LOWER(c.name) = :name')
            ->setParameter('name', mb_strtolower(trim($name)))
            ->orderBy('c.id', 'DESC')
            ->setMaxResults(5)
            ->getQuery()
            ->getResult();

        if ($clients === []) {
            return null;
        }

        $found = array_map(static fn (Client $client): string => $client->getId()?->toRfc4122() . ' (created ' . $client->getCreated()?->format('d/m/Y H:i') . ')', $clients);

        return 'a client of that name exists already: ' . implode(', ', $found) . '. Use its id. If several have it, ask the person which one. Only if the person says it is somebody else of the same name, call create_resource again with "' . self::HOMONYM . '": true in data.';
    }

    /**
     * Why a quote or an invoice is not made, when the same one was just
     * drafted: same client, same lines. A copy that is wanted has its own tool.
     *
     * @param array<string, mixed> $arguments
     */
    private function draftJustMade(string $name, array $arguments): ?string
    {
        $lines = is_array($arguments['lines'] ?? null) ? $arguments['lines'] : [];
        [$class, $status, $kind] = $name === 'create_quote' ? [Quote::class, QuoteStatus::Draft, 'quote'] : [Invoice::class, InvoiceStatus::Draft, 'invoice'];
        $wanted = array_map(static fn (mixed $line): string => is_array($line) ? self::lineKey($line['description'] ?? '', $line['price'] ?? 0, $line['qty'] ?? 1) : '', $lines);

        /** @var list<Quote|Invoice> $drafts */
        $drafts = $this->entityManager->getRepository($class)->findBy(['client' => Ulid::fromString((string) $arguments['client_id']), 'status' => $status], ['id' => 'DESC'], 20);

        foreach ($drafts as $draft) {
            $made = [];

            foreach ($draft->getLines() as $line) {
                $made[] = self::lineKey($line->getDescription(), $line->getPrice(), $line->getQty());
            }

            if ($made === array_values($wanted) && $this->clock->now()->getTimestamp() - (int) $draft->getCreated()?->getTimestamp() < self::SAME_DRAFT_FOR) {
                return 'this ' . $kind . ' was just made, with the same client and lines, and is still a draft: id ' . $draft->getId()?->toRfc4122() . '. Do not make it again: go on with that one (update_' . $kind . ' to change it). If the person asks for a second one, use clone_' . $kind . '.';
            }
        }

        return null;
    }

    private static function lineKey(mixed $description, mixed $price, mixed $quantity): string
    {
        $number = static fn (mixed $value): string => rtrim(rtrim(sprintf('%.6F', (float) (is_scalar($value) || $value instanceof Stringable ? (string) $value : 0)), '0'), '.');

        return mb_strtolower(trim(is_scalar($description) ? (string) $description : '')) . '|' . $number($price) . '|' . $number($quantity);
    }

    /**
     * Every amount of a result written as the person reads it: "10000" in
     * a document in EUR is « 100,00 € ». The currency is the nearest one
     * given beside it or above it. Amounts come as strings of digits, in a
     * field named for one (total, price…) or listed under one (by_activity
     * → services_bnc); integers are counts and are left.
     */
    public static function readableAmounts(mixed $value, string $currency, ?string $key = null, bool $underAmount = false): mixed
    {
        if (is_array($value)) {
            $currency = is_string($value['currency'] ?? null) && $value['currency'] !== '' ? $value['currency'] : $currency;
            $amounts = $key !== null && (self::isAmountField($key) || str_starts_with($key, 'by_'));
            $readable = [];

            foreach ($value as $field => $item) {
                $readable[$field] = is_string($field)
                    ? self::readableAmounts($item, $currency, $field, $amounts)
                    : self::readableAmounts($item, $currency, $key, $underAmount);
            }

            return $readable;
        }

        if ($key === null || ! is_string($value) || preg_match('/^-?\d+$/', $value) !== 1 || preg_match(self::NOT_AMOUNT_FIELD, $key) === 1 || ! ($underAmount || self::isAmountField($key))) {
            return $value;
        }

        $negative = str_starts_with($value, '-');
        $digits = str_pad(ltrim($value, '-'), 3, '0', STR_PAD_LEFT);
        $units = number_format((int) substr($digits, 0, -2), 0, '', "\u{202f}");

        return ($negative ? '-' : '') . $units . ',' . substr($digits, -2) . ' ' . ($currency === 'EUR' ? '€' : $currency);
    }

    /**
     * The other way: an amount the model copied as it read it (« 100,00 € »)
     * goes back to the tool in the minor unit, 10000.
     */
    public static function minorAmounts(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::minorAmounts(...), $value);
        }

        if (! is_string($value) || preg_match('/^(-?)([\d\s\x{202f}\x{a0}.]+),(\d{2})\s*(€|[A-Z]{3})$/u', trim($value), $match) !== 1) {
            return $value;
        }

        return (int) ($match[1] . preg_replace('/\D/', '', $match[2]) . $match[3]);
    }

    /**
     * Where the person sees the whole of a list too long to be given.
     *
     * @param array<string, mixed> $arguments
     */
    private function listPage(string $tool, array $arguments): ?string
    {
        $route = self::LIST_PAGES[$tool] ?? null;

        if ($tool === 'list_resource' && is_string($arguments['resource'] ?? null)) {
            $route = self::RESOURCE_PAGES[$arguments['resource']] ?? null;
        }

        return $route === null ? null : $this->urls->generate($route, [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private static function isAmountField(string $key): bool
    {
        return preg_match(self::AMOUNT_FIELD, $key) === 1 && preg_match(self::NOT_AMOUNT_FIELD, $key) !== 1;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string>         $scopes
     */
    private function execute(string $name, array $arguments, array $scopes): string
    {
        $request = $this->requestStack->getMainRequest();
        $request?->attributes->set(McpOAuthAuthenticator::ATTR_SCOPES, $scopes);

        if (! $this->entityManager->isOpen()) {
            // An earlier tool of the request was refused by the database: nothing more can be saved or read safely.
            return 'Error: an earlier change of this request failed, so nothing more can be done now. Tell the person what was made and ask them to ask again for the rest.';
        }

        // Said for the check and the card, not a field of the client.
        if ($name === 'create_resource' && is_array($arguments['data'] ?? null)) {
            unset($arguments['data'][self::HOMONYM]);
        }

        try {
            $tool = $this->registry->getTool($name);
            // The SDK reads the MCP session from the arguments; there is none here.
            $result = $this->handler->handle($tool, [...$this->normalised($tool->tool->inputSchema, self::minorAmounts($arguments)), '_session' => null]);

            if ($result === [] || $result === null) {
                return 'Nothing found. Try one distinctive word (a name, a number), or a list_* tool.';
            }

            // Pages of the documentation: no amount of the company's in them.
            if ($name === 'search_documentation' && is_string($result)) {
                return $result;
            }

            // The tools give amounts in the minor unit. Reminded to divide by
            // 100, the model still read "8997" as 8 997 € (24/11/2026), then
            // a 100 € invoice as 10 € (27/11/2026): it is given them written.
            $readable = self::readableAmounts($result, 'EUR');
            $encoded = match (true) {
                is_string($readable) => $readable,
                is_array($readable) => ResultFitter::encode($readable, Assistant::MAX_RESULT - mb_strlen(self::AMOUNTS_NOTE) - 1, $this->listPage($name, $arguments)),
                default => json_encode($readable, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            };

            return self::AMOUNTS_NOTE . "\n" . $encoded;
        } catch (ToolCallException $e) {
            return 'Error: ' . $e->getMessage();
        } catch (JsonException) {
            return 'Error: the result could not be encoded.';
        } catch (RegistryException $e) {
            // The arguments against the tool's parameters: « Missing required argument `changes` ».
            return 'Error: ' . $e->getMessage();
        } catch (Throwable $e) {
            // Never shown to the model, which only learns the arguments did not fit.
            $this->logger->warning('An assistant tool failed.', ['tool' => $name, 'exception' => $e]);

            return 'Error: the tool failed with these arguments. Check them against the tool\'s parameters: ids are the ULIDs that search and the list_* tools return, and an object is given as an object.';
        } finally {
            $request?->attributes->remove(McpOAuthAuthenticator::ATTR_SCOPES);
        }
    }

    /**
     * The arguments put the way the tool takes them, where there is only one
     * way to read them: the fields of an update given beside the object
     * that should hold them (`{"quote_id": …, "lines": […]}` for
     * `{"quote_id": …, "changes": {"lines": […]}}`), `id` for the one id
     * the tool asks for, objects sent as JSON text. Mistral did all three,
     * and was refused a dozen times in a row (26/11/2026).
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function normalised(array $schema, array $arguments): array
    {
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];

        // « id » for the one *_id the tool requires.
        $ids = array_values(array_filter($required, static fn (mixed $name): bool => is_string($name) && str_ends_with($name, '_id')));

        if (\count($ids) === 1 && ! isset($properties['id']) && \array_key_exists('id', $arguments) && ! \array_key_exists($ids[0], $arguments)) {
            $arguments[$ids[0]] = $arguments['id'];
            unset($arguments['id']);
        }

        $arguments = $this->decodedArguments($schema, $arguments);

        // Loose fields into the one object that holds the changes.
        foreach (['changes', 'data'] as $holder) {
            if (! isset($properties[$holder]) || ($properties[$holder]['type'] ?? null) !== 'object' || isset($arguments[$holder])) {
                continue;
            }

            $loose = array_diff_key($arguments, $properties);

            if ($loose !== []) {
                $arguments = [...array_intersect_key($arguments, $properties), $holder => $loose];
            }
        }

        return $arguments;
    }

    /**
     * The arguments as the tool takes them: a small model often sends an
     * object or a list as JSON text (`"changes": "{\"subject\": …}"`), which
     * the tool's type check would refuse.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function decodedArguments(array $schema, array $arguments): array
    {
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];

        foreach ($arguments as $key => $value) {
            $type = $properties[$key]['type'] ?? null;
            $types = is_array($type) ? $type : [$type];

            if (! is_string($value) || (! in_array('object', $types, true) && ! in_array('array', $types, true))) {
                continue;
            }

            try {
                $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }

            if (is_array($decoded)) {
                $arguments[$key] = $decoded;
            }
        }

        return $arguments;
    }

    /**
     * @return list<Tool>
     */
    private function offeredTools(): array
    {
        $tools = [];
        foreach ($this->allTools() as $tool) {
            if ($this->isOffered($tool->name)) {
                $tools[] = $tool;
            }
        }

        return $tools;
    }

    /**
     * @return list<Tool>
     */
    private function allTools(): array
    {
        // The loaders fill the registry when the server is built: once.
        if (! $this->built) {
            $this->builder->build();
            $this->built = true;
        }

        $tools = [];
        foreach ($this->registry->getTools() as $tool) {
            if ($tool instanceof Tool) {
                $tools[] = $tool;
            }
        }

        return $tools;
    }

    private function isOffered(string $name): bool
    {
        $this->allTools();

        try {
            $handler = $this->registry->getTool($name)->handler;
        } catch (Throwable) {
            return false;
        }

        if (! is_array($handler) || ! is_string($handler[0] ?? null) || ! is_string($handler[1] ?? null)) {
            return false;
        }

        $scopes = array_map(
            static fn (ReflectionAttribute $attribute): McpScope => $attribute->newInstance()->scope,
            new ReflectionMethod($handler[0], $handler[1])->getAttributes(McpScopeRequired::class),
        );

        // A tool that says nothing is not trusted to only read.
        if ($scopes === []) {
            return false;
        }

        // A tool that writes, the books included, declares Write among its scopes.
        if (in_array(McpScope::Write, $scopes, true)) {
            return in_array($name, self::WRITE_TOOLS, true);
        }

        return array_diff(array_map(static fn (McpScope $scope): string => $scope->value, $scopes), self::SCOPES) === [];
    }
}
