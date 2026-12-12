<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Llm\LlmClient;
use App\Llm\LlmRequest;
use App\Llm\LlmResponse;

/**
 * Test double that records every request and answers with queued texts.
 */
final class RecordingLlm implements LlmClient
{
    /** @var list<LlmRequest> */
    public array $requests = [];

    /**
     * @param  list<string>  $answers
     * @param  list<array{url: string, title: string}>  $citations  returned with every answer
     */
    public function __construct(
        private readonly bool $cloud,
        private array $answers = ['{}'],
        private readonly bool $webSearch = false,
        private readonly string $label = 'recording',
        private readonly array $citations = [],
    ) {}

    public function name(): string
    {
        return $this->label;
    }

    public function isCloud(): bool
    {
        return $this->cloud;
    }

    public function supportsWebSearch(): bool
    {
        return $this->webSearch;
    }

    public function isFake(): bool
    {
        return true;
    }

    public function complete(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;
        $text = count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];

        return new LlmResponse(text: $text, driver: $this->label, citations: $this->citations);
    }
}
