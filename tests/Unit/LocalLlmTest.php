<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DataClassification;
use App\Llm\Clients\LocalLlm;
use App\Llm\Exceptions\LlmException;
use App\Llm\LlmRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LocalLlmTest extends TestCase
{
    private const ENDPOINT = 'http://llm.internal:8080/v1/chat/completions';

    private function client(?string $apiKey = null): LocalLlm
    {
        return new LocalLlm(
            http: $this->app->make(HttpFactory::class),
            baseUrl: 'http://llm.internal:8080/v1/',
            model: 'qwen3-32b-instruct',
            apiKey: $apiKey,
            maxTokens: 2048,
            timeout: 120,
        );
    }

    /**
     * @param  array<string, mixed>|null  $schema
     */
    private function request(?array $schema = null, ?int $maxTokens = null): LlmRequest
    {
        return new LlmRequest(
            purpose: 'persona_refinement',
            system: 'You refine personas.',
            prompt: 'Briefing: confidential client data',
            classification: DataClassification::ClientConfidential,
            schema: $schema,
            maxTokens: $maxTokens,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function completion(string $content): array
    {
        return [
            'id' => 'chatcmpl-123',
            'object' => 'chat.completion',
            'model' => 'qwen3-32b-instruct',
            'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 812, 'completion_tokens' => 157, 'total_tokens' => 969],
        ];
    }

    public function test_it_is_a_local_client(): void
    {
        $client = $this->client();

        $this->assertFalse($client->isCloud());
        $this->assertFalse($client->supportsWebSearch());
        $this->assertFalse($client->isFake());
        $this->assertSame('local:qwen3-32b-instruct', $client->name());
    }

    public function test_it_posts_chat_completions_to_the_configured_base_url_and_model(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->completion('Hallo'))]);

        $this->client()->complete($this->request());

        Http::assertSent(fn (Request $r): bool => $r->url() === self::ENDPOINT
            && $r->method() === 'POST'
            && $r->hasHeader('Accept', 'application/json')
            && ! $r->hasHeader('Authorization')
            && $r['model'] === 'qwen3-32b-instruct'
            && $r['messages'] === [
                ['role' => 'system', 'content' => 'You refine personas.'],
                ['role' => 'user', 'content' => 'Briefing: confidential client data'],
            ]
            && $r['max_tokens'] === 2048
            && $r['temperature'] === 0.2
            && ! isset($r['response_format']));
        Http::assertSentCount(1);
    }

    public function test_api_key_schema_and_request_max_tokens_are_sent(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->completion('{"ok":true}'))]);

        /** @var array<string, mixed> $schema */
        $schema = ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok']];
        $this->client(apiKey: 'local-key')->complete($this->request($schema, maxTokens: 512));

        Http::assertSent(fn (Request $r): bool => $r->url() === self::ENDPOINT
            && $r->hasHeader('Authorization', 'Bearer local-key')
            && ! str_contains($r->url(), 'local-key')
            && $r['max_tokens'] === 512
            && $r['response_format'] === [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'persona_refinement', 'schema' => $schema, 'strict' => true],
            ]);
    }

    public function test_the_response_is_parsed_and_think_blocks_are_stripped(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->completion("<think>\nThe user wants JSON.\n</think>\n\n  {\"personas\": []}  "))]);

        $response = $this->client()->complete($this->request());

        $this->assertSame('{"personas": []}', $response->text);
        $this->assertSame('local:qwen3-32b-instruct', $response->driver);
        $this->assertSame(812, $response->inputTokens);
        $this->assertSame(157, $response->outputTokens);
        $this->assertSame([], $response->citations);
    }

    public function test_missing_usage_defaults_to_zero_tokens(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'ok']]]])]);

        $response = $this->client()->complete($this->request());

        $this->assertSame('ok', $response->text);
        $this->assertSame(0, $response->inputTokens);
        $this->assertSame(0, $response->outputTokens);
    }

    public function test_a_response_without_message_content_throws(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['choices' => []])]);

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('Local model returned no message content.');

        $this->client()->complete($this->request());
    }

    public function test_an_http_error_is_wrapped_in_an_llm_exception(): void
    {
        Http::fake([self::ENDPOINT => Http::response(['error' => ['message' => 'model not loaded']], 500)]);

        try {
            $this->client(apiKey: 'local-key')->complete($this->request());
            $this->fail('Expected LlmException.');
        } catch (LlmException $e) {
            $this->assertSame(LlmException::class, $e::class);
            $this->assertStringStartsWith('Local model request failed: ', $e->getMessage());
            $this->assertInstanceOf(RequestException::class, $e->getPrevious());
            $this->assertStringNotContainsString('local-key', $e->getMessage());
        }
    }

    public function test_a_connection_failure_is_wrapped_in_an_llm_exception(): void
    {
        Http::fake([self::ENDPOINT => Http::failedConnection('Connection refused')]);

        try {
            $this->client()->complete($this->request());
            $this->fail('Expected LlmException.');
        } catch (LlmException $e) {
            $this->assertStringStartsWith('Local model request failed: ', $e->getMessage());
            $this->assertInstanceOf(ConnectionException::class, $e->getPrevious());
        }
    }
}
