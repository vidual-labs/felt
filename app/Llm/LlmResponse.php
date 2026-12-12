<?php

declare(strict_types=1);

namespace App\Llm;

final readonly class LlmResponse
{
    /**
     * @param  list<array{url: string, title: string}>  $citations  web pages consulted by the model
     */
    public function __construct(
        public string $text,
        public string $driver,
        public array $citations = [],
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
