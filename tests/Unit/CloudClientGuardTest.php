<?php

declare(strict_types=1);

namespace Tests\Unit;

use Anthropic\Client;
use App\Enums\DataClassification;
use App\Llm\Clients\CloudLlm;
use App\Llm\Clients\FakeLlm;
use App\Llm\Exceptions\ClassificationViolation;
use App\Llm\LlmRequest;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use PHPUnit\Framework\TestCase;

/**
 * The cloud clients refuse confidential data themselves, independent of the router.
 */
final class CloudClientGuardTest extends TestCase
{
    public function test_cloud_llm_refuses_confidential_requests_before_any_http_call(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([]));
        $stack->push(Middleware::history($history));

        $client = new CloudLlm(
            new Client(apiKey: 'test-key-not-used', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]),
            model: 'claude-opus-5-5',
        );

        try {
            $client->complete(new LlmRequest('test', 'system', 'secret client data', DataClassification::ClientConfidential));
            $this->fail('Expected ClassificationViolation.');
        } catch (ClassificationViolation) {
            $this->assertSame([], $history, 'No HTTP request may be sent for confidential data.');
        }
    }

    public function test_fake_cloud_model_refuses_confidential_requests(): void
    {
        $fake = new FakeLlm(cloud: true);

        $this->expectException(ClassificationViolation::class);

        try {
            $fake->complete(new LlmRequest('persona_refinement', 's', 'p', DataClassification::ClientConfidential));
        } finally {
            $this->assertSame([], $fake->calls);
        }
    }
}
