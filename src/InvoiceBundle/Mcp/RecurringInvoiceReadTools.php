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

namespace Augias\InvoiceBundle\Mcp;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Repository\ClientRepository;
use Augias\CoreBundle\Doctrine\NotArchived;
use Augias\InvoiceBundle\Enum\RecurringInvoiceStatus;
use Augias\InvoiceBundle\Repository\RecurringInvoiceRepository;
use Augias\McpBundle\Mcp\Attribute\McpScopeRequired;
use Augias\McpBundle\Mcp\McpScopeGuard;
use Augias\McpBundle\Mcp\Tool\EntityNormalizer;
use Augias\McpBundle\Mcp\Tool\ListTotals;
use Augias\McpBundle\Mcp\Tool\UlidParser;
use Augias\McpBundle\Security\McpScope;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;
use Symfony\Bridge\Doctrine\Types\UlidType;

final readonly class RecurringInvoiceReadTools
{
    public function __construct(
        private RecurringInvoiceRepository $recurringInvoiceRepository,
        private ClientRepository $clientRepository,
        private EntityNormalizer $normalizer,
        private McpScopeGuard $scopeGuard,
    ) {
    }

    /**
     * List recurring invoices filtered by status, optionally scoped to a client.
     *
     * @param string|null $status    One of: new, active, complete, draft, paused, cancelled, archived (optional)
     * @param string|null $client_id Optional client ULID
     * @param int         $limit     Max rows (1..100)
     *
     * @return array{total: int, totals: list<array<string, int|string>>, count: int, results: list<array<string, mixed>>}
     */
    #[McpTool(name: 'list_recurring_invoices', description: 'List recurring invoices, optionally filtered by status and/or client.')]
    #[McpScopeRequired(McpScope::Read)]
    public function listRecurringInvoices(?string $status = null, ?string $client_id = null, int $limit = 25): array
    {
        $this->scopeGuard->require(McpScope::Read);
        $limit = max(1, min($limit, 100));

        $qb = NotArchived::in($this->recurringInvoiceRepository->createQueryBuilder('r'), 'r')
            ->orderBy('r.created', 'DESC')
            ->setMaxResults($limit);

        if ($status !== null) {
            $statusEnum = RecurringInvoiceStatus::tryFrom($status);

            if ($statusEnum === null) {
                throw new ToolCallException(sprintf(
                    'Invalid status "%s". Valid values: %s.',
                    $status,
                    implode(', ', array_map(static fn (RecurringInvoiceStatus $s): string => $s->value, RecurringInvoiceStatus::cases())),
                ));
            }

            $qb->andWhere('r.status = :status')->setParameter('status', $statusEnum);
        }

        if ($client_id !== null) {
            $client = $this->clientRepository->find(UlidParser::parse($client_id, 'client_id'));

            if (! $client instanceof Client) {
                throw new ToolCallException(sprintf('Client %s not found.', $client_id));
            }

            $qb->andWhere('r.client = :client')->setParameter('client', $client->getId(), UlidType::NAME);
        }

        $results = $this->normalizer->normalizeMany($qb->getQuery()->getResult());

        return [...ListTotals::ofDocuments($qb, ['total']), 'count' => count($results), 'results' => $results];
    }
}
