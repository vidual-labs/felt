<?php

declare(strict_types=1);

namespace App\Llm;

use App\Enums\DataClassification;

final readonly class LlmRequest
{
    /**
     * @param  array<string, mixed>|null  $schema  JSON schema the answer must match (structured output)
     * @param  array<string, mixed>  $context  structured inputs of the prompt; used by the fake model, never sent anywhere
     */
    public function __construct(
        public string $purpose,
        public string $system,
        public string $prompt,
        public DataClassification $classification,
        public ?array $schema = null,
        public bool $webSearch = false,
        public ?int $maxTokens = null,
        public array $context = [],
    ) {}

    public function withPrompt(string $prompt): self
    {
        return new self(
            $this->purpose, $this->system, $prompt, $this->classification,
            $this->schema, $this->webSearch, $this->maxTokens, $this->context,
        );
    }
}
