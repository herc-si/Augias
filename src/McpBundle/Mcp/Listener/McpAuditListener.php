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

namespace Augias\McpBundle\Mcp\Listener;

use Augias\McpBundle\Entity\McpAccessToken;
use Augias\McpBundle\Entity\McpToolCall;
use Augias\McpBundle\Repository\McpToolCallRepository;
use Augias\McpBundle\Security\McpOAuthAuthenticator;
use Augias\UserBundle\Entity\User;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use WeakMap;
use function array_filter;
use function array_is_list;
use function array_values;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function microtime;
use function round;
use function str_starts_with;

/**
 * Logs every MCP request to the monolog "mcp" channel with the tool name
 * (parsed from the JSON-RPC body), user, company, scopes, response status,
 * and latency; and writes each tool call in the journal the member sees
 * ({@see McpToolCall}), which outlives the logs.
 */
final class McpAuditListener
{
    /**
     * Weak: a request that ends without a response takes its entry with it.
     *
     * @var WeakMap<Request, array{start: float, method: string|null, calls: list<array{id: mixed, tool: string}>}>
     */
    private WeakMap $pending;

    public function __construct(
        #[Autowire(service: 'monolog.logger.mcp')]
        private readonly LoggerInterface $logger,
        private readonly Security $security,
        private readonly McpToolCallRepository $toolCalls,
        private readonly ClockInterface $clock,
    ) {
        $this->pending = new WeakMap();
    }

    #[AsEventListener(event: RequestEvent::class, priority: 16)]
    public function onRequest(RequestEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if (! str_starts_with($request->getPathInfo(), '/_mcp')) {
            return;
        }

        $messages = self::messages($request->getContent());
        $method = $messages[0]['method'] ?? null;
        $calls = [];

        foreach ($messages as $message) {
            $tool = is_array($message['params'] ?? null) ? $message['params']['name'] ?? null : null;

            if ('tools/call' === ($message['method'] ?? null) && is_string($tool) && '' !== $tool) {
                $calls[] = ['id' => $message['id'] ?? null, 'tool' => $tool];
            }
        }

        $this->pending[$request] = [
            'start' => microtime(true),
            'method' => is_string($method) ? $method : null,
            'calls' => $calls,
        ];
    }

    #[AsEventListener(event: ResponseEvent::class, priority: -16)]
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();

        if (! $event->isMainRequest() || ! isset($this->pending[$request])) {
            return;
        }

        $state = $this->pending[$request];
        unset($this->pending[$request]);

        $latencyMs = (int) round((microtime(true) - $state['start']) * 1000);
        $user = $this->security->getUser();

        $this->logger->info('mcp.request', [
            'method' => $state['method'],
            'tool' => $state['calls'][0]['tool'] ?? null,
            'status' => $event->getResponse()->getStatusCode(),
            'latency_ms' => $latencyMs,
            'user_id' => $user instanceof User ? $user->getId()?->toRfc4122() : null,
            'company_id' => $request->attributes->get(McpOAuthAuthenticator::ATTR_COMPANY_ID),
            'scopes' => $request->attributes->get(McpOAuthAuthenticator::ATTR_SCOPES, []),
            'access_token_id' => $request->attributes->get(McpOAuthAuthenticator::ATTR_ACCESS_TOKEN_ID),
            'ip' => $request->getClientIp(),
        ]);

        $token = $request->attributes->get(McpOAuthAuthenticator::ATTR_ACCESS_TOKEN);

        // Without a valid token there is nobody to write it down for.
        if ([] === $state['calls'] || ! $token instanceof McpAccessToken) {
            return;
        }

        $this->journal($token, $state['calls'], $event->getResponse());
    }

    /**
     * @param list<array{id: mixed, tool: string}> $calls
     */
    private function journal(McpAccessToken $token, array $calls, Response $response): void
    {
        $answers = [];

        foreach (self::messages((string) $response->getContent()) as $answer) {
            $id = $answer['id'] ?? null;

            if (is_int($id) || is_string($id)) {
                $answers[$id] = $answer;
            }
        }

        try {
            foreach ($calls as $call) {
                $answer = is_int($call['id']) || is_string($call['id']) ? $answers[$call['id']] ?? [] : [];
                $failed = ! $response->isSuccessful()
                    || isset($answer['error'])
                    || (is_array($answer['result'] ?? null) && true === ($answer['result']['isError'] ?? false));

                $this->toolCalls->record($token, $call['tool'], $failed, $this->clock->now());
            }
        } catch (DbalException $exception) {
            // The tool has run: its answer matters more than this line.
            $this->logger->error('mcp.journal_failed', ['exception' => $exception]);
        }
    }

    /**
     * The JSON-RPC messages of a body: one, or a batch.
     *
     * @return list<array<array-key, mixed>>
     */
    private static function messages(string $body): array
    {
        $parsed = json_decode($body, true);

        if (! is_array($parsed)) {
            return [];
        }

        return array_values(array_filter(array_is_list($parsed) ? $parsed : [$parsed], is_array(...)));
    }
}
