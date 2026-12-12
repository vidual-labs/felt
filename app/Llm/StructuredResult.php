<?php

declare(strict_types=1);

namespace App\Llm;

final readonly class StructuredResult
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public array $data,
        public LlmResponse $response,
        public int $attempts,
    ) {}
}
