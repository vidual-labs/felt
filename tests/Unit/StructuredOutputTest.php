<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DataClassification;
use App\Llm\Exceptions\StructuredOutputFailed;
use App\Llm\LlmRouter;
use App\Llm\PromptRenderer;
use App\Llm\StructuredOutput;
use App\Personas\PersonaGenerator;
use App\Support\JsonSchemaValidator;
use Tests\Support\RecordingLlm;
use Tests\TestCase;

final class StructuredOutputTest extends TestCase
{
    private const VALID = '{"signals":[{"kind":"offer","title":"Natural wines","content":"The bar serves natural wines.","source_url":"https://example.org","weight":0.8}]}';

    /** @return array<string, string> */
    private function vars(): array
    {
        return ['client_name' => 'Test', 'offer_description' => 'Wine bar', 'language' => 'de', 'pages' => 'Page text'];
    }

    private function structured(RecordingLlm $cloud, ?RecordingLlm $local = null): StructuredOutput
    {
        return new StructuredOutput(new LlmRouter($cloud, $local), app(PromptRenderer::class), app(JsonSchemaValidator::class), retries: 2);
    }

    public function test_it_retries_with_the_validation_errors_until_the_answer_matches_the_schema(): void
    {
        $cloud = new RecordingLlm(cloud: true, answers: ['not json at all', '{"signals":[{"kind":"nonsense"}]}', self::VALID]);

        $result = $this->structured($cloud)->generate('website_signals', $this->vars(), DataClassification::Public, schema: 'signals');

        $this->assertSame(3, $result->attempts);
        $this->assertSame('Natural wines', $result->data['signals'][0]['title']);
        $this->assertCount(3, $cloud->requests);
        $this->assertStringContainsString('did not match the required JSON schema', $cloud->requests[2]->prompt);
        $this->assertNotNull($cloud->requests[0]->schema);
    }

    public function test_extra_rules_are_checked_and_fed_back_like_schema_errors(): void
    {
        $second = str_replace('Natural wines', 'Orange wines', self::VALID);
        $cloud = new RecordingLlm(cloud: true, answers: [self::VALID, $second]);

        $result = $this->structured($cloud)->generate(
            'website_signals', $this->vars(), DataClassification::Public, schema: 'signals',
            check: static fn (array $data): array => $data['signals'][0]['title'] === 'Natural wines' ? ['Pick a different title.'] : [],
        );

        $this->assertSame(2, $result->attempts);
        $this->assertSame('Orange wines', $result->data['signals'][0]['title']);
        $this->assertStringContainsString('Pick a different title.', $cloud->requests[1]->prompt);
    }

    public function test_the_persona_set_needs_three_to_six_personas_with_exactly_one_negative(): void
    {
        $set = static fn (string ...$types): array => ['personas' => array_map(static fn (string $t): array => ['type' => $t], $types)];

        $this->assertSame([], PersonaGenerator::checkPersonaSet($set('buyer', 'user', 'negative')));
        $this->assertCount(1, PersonaGenerator::checkPersonaSet($set('buyer', 'user', 'influencer')));
        $this->assertCount(1, PersonaGenerator::checkPersonaSet($set('buyer', 'negative', 'negative')));
        $this->assertCount(2, PersonaGenerator::checkPersonaSet($set('buyer', 'user')));
        $this->assertSame([], PersonaGenerator::checkPersonaSet(['personas' => [['type' => 'negative'], ['name' => 'No type'], 'not a persona']]));
    }

    public function test_it_gives_up_after_the_configured_retries(): void
    {
        $cloud = new RecordingLlm(cloud: true, answers: ['{"signals":"nope"}']);

        $this->expectException(StructuredOutputFailed::class);

        try {
            $this->structured($cloud)->generate('website_signals', $this->vars(), DataClassification::Public, schema: 'signals');
        } finally {
            $this->assertCount(3, $cloud->requests);
        }
    }

    public function test_confidential_generation_only_reaches_the_local_model(): void
    {
        $cloud = new RecordingLlm(cloud: true, answers: [self::VALID]);
        $local = new RecordingLlm(cloud: false, answers: [self::VALID]);

        $this->structured($cloud, $local)->generate('website_signals', $this->vars(), DataClassification::ClientConfidential, schema: 'signals');

        $this->assertCount(0, $cloud->requests);
        $this->assertCount(1, $local->requests);
    }

    public function test_json_is_extracted_from_fenced_or_chatty_answers(): void
    {
        $this->assertSame(['a' => 1], StructuredOutput::extractJson("Here you go:\n```json\n{\"a\": 1}\n```"));
        $this->assertSame(['a' => ['b' => '}']], StructuredOutput::extractJson('Sure. {"a": {"b": "}"}} Done.'));
        $this->assertNull(StructuredOutput::extractJson('no json'));
    }
}
