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

namespace Augias\McpBundle\Assistant;

use Augias\BillBundle\Entity\Bill;
use Augias\BillBundle\Enum\BillStatus;
use Augias\CatalogBundle\Entity\Product;
use Augias\ClientBundle\Entity\Address;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Contact;
use Augias\CoreBundle\Entity\Category;
use Augias\InvoiceBundle\Entity\CreditNote;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\QuoteBundle\Entity\Quote;
use Augias\TaxBundle\Entity\Tax;
use Doctrine\ORM\EntityManagerInterface;
use Locale;
use NumberFormatter;
use Stringable;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use function array_filter;
use function array_is_list;
use function array_map;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_numeric;
use function is_scalar;
use function is_string;
use function mb_strimwidth;
use function preg_match;
use function sprintf;
use function str_contains;

/**
 * What a proposed change will do, in words the person can check before
 * confirming it: names in place of identifiers, amounts in place of cents,
 * every line of a document. Built from the arguments the model gave, never
 * from what it says about them.
 *
 * Identifiers are looked up through the company filter: one that is not the
 * open company's shows as unknown, and the tool would refuse it anyway.
 *
 * @see \Augias\McpBundle\Tests\Assistant\ActionPreviewTest
 */
final readonly class ActionPreview
{
    /** Arguments that hold an identifier, and what it names. */
    private const array REFERENCES = [
        'client_id' => Client::class,
        'product_id' => Product::class,
        'category_id' => Category::class,
        'tax_id' => Tax::class,
        'address_id' => Address::class,
        'quote_id' => Quote::class,
        'invoice_id' => Invoice::class,
        'supplier_id' => Client::class,
        'bill_id' => Bill::class,
        'credited_bill_id' => Bill::class,
        'credit_note_id' => CreditNote::class,
    ];

    /** Arguments holding a code, and where its label is translated. */
    private const array CODES = [
        'unit' => 'catalog.unit.',
        'type' => 'catalog.type.',
        'discount_type' => 'assistant.value.discount_type.',
        'resource' => 'assistant.value.resource.',
        'transition' => 'assistant.value.transition.',
        'kind' => 'bill.kind.',
        'reason' => 'credit_note.reason.',
        'supply_type' => 'assistant.value.supply_type.',
        'method' => 'accounting.settlement_method.',
    ];

    /** Arguments in the minor unit. */
    private const array AMOUNTS = ['price', 'amount', 'sale_price', 'purchase_price', 'total', 'total_amount', 'tax_amount'];

    /** What delete_document deletes. */
    private const array DOCUMENTS = [
        'invoice' => Invoice::class,
        'quote' => Quote::class,
        'credit_note' => CreditNote::class,
        'bill' => Bill::class,
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * The whole of a card: a change alone as describe() puts it, several
     * one below the other, each with its details.
     *
     * @param list<array{tool: string, arguments: array<string, mixed>}> $steps
     *
     * @return array{title: string, details: list<array{label: string, value: string}>}
     */
    public function describeAll(array $steps): array
    {
        $names = [];
        $details = [];
        $previews = [];

        foreach ($steps as $index => $step) {
            $arguments = $step['arguments'];

            if (is_array($arguments['lines'] ?? null)) {
                $arguments['lines'] = AssistantToolbox::plannedLines($arguments['lines'], $steps);
            }

            // The currency of a client made on the same card.
            $reference = is_string($arguments['client_id'] ?? null) && preg_match('/^@(\d+)$/', $arguments['client_id'], $match) === 1 ? (int) $match[1] - 1 : null;
            $currency = $reference !== null ? ($steps[$reference]['arguments']['data']['currency_code'] ?? null) : null;

            $preview = $this->describe($step['tool'], AssistantToolbox::resolved($arguments, $names), is_string($currency) ? $currency : null, $reference !== null);
            $name = $step['arguments']['data']['name'] ?? $step['arguments']['name'] ?? $step['arguments']['subject'] ?? null;
            $names[$index + 1] = is_string($name) && $name !== '' ? $name : $preview['title'];
            $previews[] = $preview;
            $details[] = [
                'label' => ($index + 1) . '. ' . $preview['title'],
                'value' => implode("\n", array_map(static fn (array $detail): string => $detail['label'] . (str_contains($detail['value'], "\n") ? " :\n" : ' : ') . $detail['value'], $preview['details'])),
            ];
        }

        return \count($previews) === 1 ? $previews[0] : [
            'title' => $this->translator->trans('assistant.action.several', ['%count%' => \count($previews)]),
            'details' => $details,
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{title: string, details: list<array{label: string, value: string}>}
     */
    public function describe(string $tool, array $arguments, ?string $currency = null, bool $newClient = false): array
    {
        // Which draft goes, or is issued: its number, when it has one, says little.
        if ($tool === 'delete_document') {
            return $this->withTotal($tool, self::DOCUMENTS[$arguments['kind'] ?? ''] ?? null, $arguments['id'] ?? null);
        }

        if ($tool === 'issue_credit_note' || $tool === 'send_credit_note') {
            return $this->withTotal($tool, CreditNote::class, $arguments['credit_note_id'] ?? null);
        }

        $currency ??= $this->currency($arguments);
        $details = [];

        foreach ($arguments as $key => $value) {
            if ($value === null || $value === [] || $value === '') {
                continue;
            }

            $text = match (true) {
                $key === 'lines' && is_array($value) => $this->lines($value, $currency),
                $key === 'id' && in_array($arguments['resource'] ?? null, ['client', 'contact'], true) => $this->reference($arguments['resource'] === 'client' ? Client::class : Contact::class, $value),
                is_array($value) => $this->fields($value, $currency),
                default => $this->value((string) $key, $value, $currency),
            };

            // Told apart from the card that also creates the client.
            $field = $key === 'client_id' && in_array($tool, ['create_quote', 'create_invoice'], true) ? ($newClient ? 'new_client' : 'existing_client') : (string) $key;
            $details[] = ['label' => $this->label($field), 'value' => $text];
        }

        return ['title' => $this->translator->trans('assistant.action.' . $this->action($tool, $arguments)), 'details' => $details];
    }

    /**
     * @param class-string|null $class
     *
     * @return array{title: string, details: list<array{label: string, value: string}>}
     */
    private function withTotal(string $tool, ?string $class, mixed $id): array
    {
        $ulid = $this->ulid($id);
        $document = $class !== null && $ulid instanceof Ulid ? $this->entityManager->find($class, $ulid) : null;
        $label = match ($class) {
            Invoice::class => 'invoice_id',
            Quote::class => 'quote_id',
            CreditNote::class => 'credit_note_id',
            default => 'bill_id',
        };
        $details = [['label' => $this->label($label), 'value' => $class === null ? $this->translator->trans('assistant.unknown') : $this->reference($class, $id)]];

        $total = match (true) {
            $document instanceof Bill => $this->money($document->getTotal()->getAmount(), $document->getCurrencyCode()),
            $document instanceof Invoice, $document instanceof Quote, $document instanceof CreditNote => $this->money((string) $document->getTotal(), $document->getClient()?->getCurrencyCode()),
            default => null,
        };

        if ($total !== null) {
            $details[] = ['label' => $this->label('total_amount'), 'value' => $total];
        }

        $subject = $document instanceof Bill ? $document->getNotes() : $document?->getSubject();

        if (is_string($subject) && $subject !== '') {
            $details[] = ['label' => $this->label($document instanceof Bill ? 'notes' : 'subject'), 'value' => mb_strimwidth($subject, 0, 120, '…')];
        }

        return ['title' => $this->translator->trans('assistant.action.' . $tool), 'details' => $details];
    }

    /**
     * The title's key: paying a draft purchase confirms it as well, which
     * the person is told before agreeing to it.
     *
     * @param array<string, mixed> $arguments
     */
    private function action(string $tool, array $arguments): string
    {
        $id = $tool === 'record_bill_payment' ? $this->ulid($arguments['bill_id'] ?? null) : null;

        if ($id instanceof Ulid) {
            $bill = $this->entityManager->find(Bill::class, $id);

            if ($bill instanceof Bill && BillStatus::Draft === $bill->getStatus()) {
                return 'record_draft_bill_payment';
            }
        }

        return $tool;
    }

    /**
     * @param array<mixed> $lines
     */
    private function lines(array $lines, ?string $currency): string
    {
        $rows = [];

        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }

            $what = is_string($line['description'] ?? null) && $line['description'] !== ''
                ? $line['description']
                : (isset($line['product_id']) ? $this->reference(Product::class, $line['product_id']) : '?');
            $qty = $line['qty'] ?? $line['quantity'] ?? 1;
            $price = isset($line['price']) ? $this->money($line['price'], $currency) : null;

            $rows[] = sprintf('%s × %s%s', is_scalar($qty) ? (string) $qty : '1', mb_strimwidth($what, 0, 120, '…'), $price !== null ? ' — ' . $price : '');
        }

        return implode("\n", $rows);
    }

    /**
     * @param array<mixed> $fields
     */
    private function fields(array $fields, ?string $currency): string
    {
        if (array_is_list($fields)) {
            return implode(', ', array_map(fn (mixed $v): string => is_scalar($v) ? (string) $v : '…', $fields));
        }

        $rows = [];
        foreach ($fields as $key => $value) {
            // A client's address, on one line: « 2 rue Ferrer, 42000 Saint-Étienne ».
            if ($key === 'address' && is_array($value)) {
                $place = implode(' ', array_filter([$value['zip'] ?? null, $value['city'] ?? null], is_string(...)));
                $parts = array_filter([$value['street1'] ?? null, $value['street2'] ?? null, $place], static fn (mixed $part): bool => is_string($part) && $part !== '');
                $rows[] = $this->label('address') . ' : ' . implode(', ', $parts);

                continue;
            }

            if ($value === null || is_array($value)) {
                continue;
            }

            $rows[] = $this->label((string) $key) . ' : ' . $this->value((string) $key, $value, $currency);
        }

        return implode("\n", $rows);
    }

    private function value(string $key, mixed $value, ?string $currency): string
    {
        if (isset(self::REFERENCES[$key]) && $this->ulid($value) instanceof Ulid) {
            return $this->reference(self::REFERENCES[$key], $value);
        }

        if (in_array($key, self::AMOUNTS, true)) {
            return $this->money($value, $currency) ?? (string) (is_scalar($value) ? $value : '');
        }

        if (isset(self::CODES[$key]) && is_string($value)) {
            $id = self::CODES[$key] . $value;
            $label = $this->translator->trans($id);

            return $label === $id ? $value : $label;
        }

        if (is_bool($value)) {
            return $this->translator->trans($value ? 'assistant.yes' : 'assistant.no');
        }

        return is_scalar($value) ? mb_strimwidth((string) $value, 0, 300, '…') : '…';
    }

    /**
     * @param class-string $class
     */
    private function reference(string $class, mixed $id): string
    {
        $ulid = $this->ulid($id);

        try {
            $entity = $ulid instanceof Ulid ? $this->entityManager->find($class, $ulid) : null;
        } catch (Throwable) {
            $entity = null;
        }

        return match (true) {
            $entity instanceof Quote => (string) ($entity->getQuoteId() ?: $this->translator->trans('assistant.draft_quote')) . ' — ' . $entity->getClient()?->getName(),
            $entity instanceof Invoice => (string) ($entity->getInvoiceId() ?: $this->translator->trans('assistant.draft_invoice')) . ' — ' . $entity->getClient()?->getName(),
            $entity instanceof CreditNote => (string) ($entity->getCreditNoteId() ?: $this->translator->trans('assistant.draft_credit_note')) . ' — ' . $entity->getClient()->getName(),
            $entity instanceof Bill => ($entity->getBillNumber() ?: $this->translator->trans('assistant.unnumbered_purchase')) . ' — ' . $entity->getSupplier()->getName(),
            $entity instanceof Stringable => (string) $entity,
            default => $this->translator->trans('assistant.unknown'),
        };
    }

    private function money(mixed $minor, ?string $currency): ?string
    {
        if (! is_numeric($minor)) {
            return null;
        }

        $locale = Locale::getDefault();

        if ($currency !== null) {
            $formatted = NumberFormatter::create($locale, NumberFormatter::CURRENCY)->formatCurrency(((float) $minor) / 100, $currency);

            if ($formatted !== false) {
                return $formatted;
            }
        }

        $formatter = NumberFormatter::create($locale, NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, 2);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 2);

        return (string) $formatter->format(((float) $minor) / 100);
    }

    /**
     * The currency amounts are in: the one named, or the client's.
     *
     * @param array<string, mixed> $arguments
     */
    private function currency(array $arguments): ?string
    {
        if (is_string($arguments['currency'] ?? null)) {
            return $arguments['currency'];
        }

        $billId = $this->ulid($arguments['bill_id'] ?? null);
        $bill = $billId instanceof Ulid ? $this->entityManager->find(Bill::class, $billId) : null;

        if ($bill instanceof Bill) {
            return $bill->getCurrencyCode();
        }

        $clientId = $this->ulid($arguments['client_id'] ?? $arguments['supplier_id'] ?? null);
        $client = $clientId instanceof Ulid ? $this->entityManager->find(Client::class, $clientId) : null;

        if ($client instanceof Client) {
            return $client->getCurrencyCode() ?? (isset($arguments['supplier_id']) ? 'EUR' : null);
        }

        // As create_bill takes it for a supplier without one.
        if (isset($arguments['supplier_name'])) {
            return 'EUR';
        }

        foreach ([Invoice::class => 'invoice_id', Quote::class => 'quote_id', CreditNote::class => 'credit_note_id'] as $class => $key) {
            $documentId = $this->ulid($arguments[$key] ?? null);
            $document = $documentId instanceof Ulid ? $this->entityManager->find($class, $documentId) : null;

            if ($document instanceof Invoice || $document instanceof Quote || $document instanceof CreditNote) {
                return $document->getClient()?->getCurrencyCode();
            }
        }

        return null;
    }

    /**
     * An identifier as the tools write them (RFC 4122) or as ULIDs are; null
     * for anything else, such as a quote number given as `quote_id`.
     */
    private function ulid(mixed $value): ?Ulid
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Ulid::fromString($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function label(string $key): string
    {
        $id = 'assistant.field.' . $key;
        $label = $this->translator->trans($id);

        return $label === $id ? $key : $label;
    }
}
