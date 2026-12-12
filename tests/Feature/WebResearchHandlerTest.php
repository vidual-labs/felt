<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Llm\LlmRouter;
use App\Llm\PromptRenderer;
use App\Llm\StructuredOutput;
use App\Models\Source;
use App\Research\Handlers\WebResearchHandler;
use App\Research\SignalWriter;
use App\Support\JsonSchemaValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\RecordingLlm;
use Tests\TestCase;

final class WebResearchHandlerTest extends TestCase
{
    use RefreshDatabase;

    private const ANSWER = '{"signals":['
        .'{"kind":"audience","title":"Retrieved","content":"Found on a page the search returned.","source_url":"https://example.org/report/","weight":0.7},'
        .'{"kind":"audience","title":"Invented","content":"A plausible page that was never retrieved.","source_url":"https://example.org/made-up","weight":0.7}'
        .']}';

    /** @param list<array{url: string, title: string}> $citations */
    private function handler(array $citations): WebResearchHandler
    {
        $cloud = new RecordingLlm(cloud: true, answers: [self::ANSWER], webSearch: true, citations: $citations);
        $router = new LlmRouter($cloud, null);

        return new WebResearchHandler(
            new StructuredOutput($router, app(PromptRenderer::class), app(JsonSchemaValidator::class)),
            $router,
            app(SignalWriter::class),
        );
    }

    public function test_only_findings_from_retrieved_pages_are_kept(): void
    {
        $source = Source::factory()->create();

        $count = $this->handler([['url' => 'https://example.org/report', 'title' => 'Report']])->handle($source);

        $this->assertSame(1, $count);
        $this->assertSame(['Retrieved'], $source->project->signals()->pluck('title')->all());
    }

    public function test_nothing_is_kept_when_the_search_retrieved_nothing(): void
    {
        $source = Source::factory()->create();

        $this->assertSame(0, $this->handler([])->handle($source));
        $this->assertSame(0, $source->project->signals()->count());
    }
}
