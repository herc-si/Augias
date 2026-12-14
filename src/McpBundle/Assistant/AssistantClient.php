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

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function mb_substr;
use function rtrim;

/**
 * The model behind the assistant, reached through an OpenAI-compatible chat
 * completions API: qwen3.5-397b-a17b on Scaleway's Generative APIs, in
 * Paris, by choice (Rémi, 14/12/2026, after the pool and actions bench:
 * gpt-oss-120b from 26/11, Mistral Small 4 at Infomaniak before), or any
 * other such service by configuration alone.
 *
 * AUGIAS_ASSISTANT_BASE_URL is the API's base, up to and without
 * `/chat/completions`; AUGIAS_ASSISTANT_API_KEY its key (from the vault);
 * AUGIAS_ASSISTANT_MODEL the model's name there. Without a base URL and a
 * key, the assistant is not offered at all.
 *
 * Each call that is answered goes into the journal with the tokens the
 * service counted (AssistantJournal::recordCompletion): what it bills.
 */
final readonly class AssistantClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'AUGIAS_ASSISTANT_BASE_URL')]
        private string $baseUrl,
        #[Autowire(env: 'AUGIAS_ASSISTANT_API_KEY')]
        private string $apiKey,
        #[Autowire(env: 'AUGIAS_ASSISTANT_MODEL')]
        private string $model,
        private ?AssistantJournal $journal = null,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->apiKey !== '' && $this->model !== '';
    }

    /**
     * One turn of the model: the message it answers with, a reply or the
     * tools it wants run.
     *
     * @param list<array<string, mixed>> $messages
     * @param list<array<string, mixed>> $tools
     * @param bool                       $mustAnswer the tools stay known, but the model may not ask for one: it answers
     *
     * @return array<string, mixed>
     *
     * @throws AssistantUnavailable when the service cannot be reached or answers with an error
     */
    public function complete(array $messages, array $tools, bool $mustAnswer = false): array
    {
        return $this->request([
            'messages' => $messages,
            'tools' => $tools,
            'tool_choice' => $mustAnswer ? 'none' : 'auto',
            'temperature' => 0.2,
        ]);
    }

    /**
     * What the model reads in a text, in the shape asked for. The text is
     * someone else's: whoever calls this checks every value before using it.
     *
     * @param array<string, mixed> $schema a JSON schema
     *
     * @return array<mixed>
     *
     * @throws AssistantUnavailable when the service cannot be reached, fails, or answers with something else
     */
    public function extract(string $instructions, string $text, string $name, array $schema): array
    {
        $message = $this->request([
            'messages' => [
                ['role' => 'system', 'content' => $instructions],
                ['role' => 'user', 'content' => $text],
            ],
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => $name, 'strict' => true, 'schema' => $schema]],
            'temperature' => 0,
        ], mb_substr('read:' . $name, 0, 64));

        $values = is_string($message['content'] ?? null) ? json_decode($message['content'], true) : null;

        if (! is_array($values)) {
            throw new AssistantUnavailable('The assistant service did not answer in the shape asked for.');
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     *
     * @throws AssistantUnavailable
     */
    private function request(array $body, ?string $purpose = null): array
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->baseUrl, '/') . '/chat/completions', [
                'auth_bearer' => $this->apiKey,
                'json' => ['model' => $this->model, ...$body],
                'timeout' => 60,
            ]);

            $data = $response->toArray(false);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            throw new AssistantUnavailable('The assistant service could not be reached: ' . $e->getMessage(), 0, $e);
        }

        $message = $data['choices'][0]['message'] ?? null;

        if ($status >= 300 || ! is_array($message)) {
            throw new AssistantUnavailable('The assistant service answered with HTTP ' . $status . '.');
        }

        // What the turn cost, for the budget of a request (Assistant::MAX_TOKENS).
        $message['_tokens'] = is_int($data['usage']['total_tokens'] ?? null) ? $data['usage']['total_tokens'] : null;

        $this->journal?->recordCompletion(
            $this->model,
            is_int($data['usage']['prompt_tokens'] ?? null) ? $data['usage']['prompt_tokens'] : null,
            is_int($data['usage']['completion_tokens'] ?? null) ? $data['usage']['completion_tokens'] : null,
            $purpose,
        );

        return $message;
    }
}
