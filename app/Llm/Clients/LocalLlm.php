<?php

declare(strict_types=1);

namespace App\Llm\Clients;

use App\Llm\Exceptions\LlmException;
use App\Llm\LlmClient;
use App\Llm\LlmRequest;
use App\Llm\LlmResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;

/**
 * Any OpenAI-compatible chat completions endpoint running inside the installation (e.g. llama.cpp server).
 * Used for everything that touches client data.
 */
final class LocalLlm implements LlmClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $baseUrl,
        private readonly string $model,
        private readonly ?string $apiKey = null,
        private readonly int $maxTokens = 4096,
        private readonly int $timeout = 300,
    ) {}

    public function name(): string
    {
        return 'local:'.$this->model;
    }

    public function isCloud(): bool
    {
        return false;
    }

    public function supportsWebSearch(): bool
    {
        return false;
    }

    public function isFake(): bool
    {
        return false;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $payload = [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->prompt],
            ],
            'max_tokens' => $request->maxTokens ?? $this->maxTokens,
            'temperature' => 0.2,
        ];

        if ($request->schema !== null) {
            // llama.cpp and most OpenAI-compatible servers constrain decoding with a JSON schema.
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => ['name' => $request->purpose, 'schema' => $request->schema, 'strict' => true],
            ];
        }

        try {
            $response = $this->http
                ->baseUrl(rtrim($this->baseUrl, '/'))
                ->timeout($this->timeout)
                ->acceptJson()
                ->when($this->apiKey !== null && $this->apiKey !== '', fn ($http) => $http->withToken((string) $this->apiKey))
                ->post('/chat/completions', $payload)
                ->throw();
        } catch (ConnectionException|RequestException $e) {
            throw new LlmException('Local model request failed: '.$e->getMessage(), previous: $e);
        }

        $content = $response->json('choices.0.message.content');
        if (! is_string($content)) {
            throw new LlmException('Local model returned no message content.');
        }

        // Reasoning models served locally may prepend a <think> block.
        $content = (string) preg_replace('/<think>.*?<\/think>/s', '', $content);

        return new LlmResponse(
            text: trim($content),
            driver: $this->name(),
            inputTokens: (int) $response->json('usage.prompt_tokens', 0),
            outputTokens: (int) $response->json('usage.completion_tokens', 0),
        );
    }
}
